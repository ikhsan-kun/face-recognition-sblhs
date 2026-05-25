<?php

namespace App\Http\Controllers;

use App\Models\AccessLog;
use App\Models\Booking;
use App\Models\DeviceConfig;
use App\Models\Tenant;
use App\Services\AccessControlService;
use App\Services\DeepFaceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class IoTController extends Controller
{
    protected AccessControlService $accessControl;
    protected DeepFaceService $deepFace;

    public function __construct(
        AccessControlService $accessControl,
        DeepFaceService $deepFace
    ) {
        $this->accessControl = $accessControl;
        $this->deepFace = $deepFace;
    }

    /**
     * Get device status
     */
    public function status(Request $request)
    {
        return response()->json([
            'success' => true,
            'status' => 'online',
            'timestamp' => now()->toIso8601String(),
            'device_id' => $request->device_id ?? 'esp32-door-001',
        ]);
    }

    /**
     * Verify access request from ESP32
     */
    public function verifyAccess(Request $request)
    {
        try {
            $rfidCode = $request->rfid_code;
            $accessMethod = $request->access_method ?? 'rfid';
            $deviceId = $request->device_id ?? 'esp32-door-001';

            Log::info("Access verification request - RFID: {$rfidCode}, Method: {$accessMethod}");

            // Find tenant by RFID
            $tenant = Tenant::where('rfid_code', $rfidCode)
                ->where('status', Tenant::STATUS_ACTIVE)
                ->first();

            // Create access log
            $accessLog = AccessLog::create([
                'tenant_id' => $tenant?->id,
                'access_type' => AccessLog::TYPE_ENTRY,
                'access_method' => $accessMethod,
                'rfid_code' => $rfidCode,
                'access_status' => $tenant ? AccessLog::STATUS_SUCCESS : AccessLog::STATUS_DENIED,
                'door_status' => AccessLog::DOOR_LOCKED,
                'notes' => null,
            ]);

            // If no tenant found, deny access
            if (!$tenant) {
                Log::warning("Access denied - Unknown RFID: {$rfidCode}");
                
                return response()->json([
                    'success' => true,
                    'access_granted' => false,
                    'message' => 'Kartu RFID tidak terdaftar',
                    'tenant_name' => null,
                ]);
            }

            // Check if tenant has valid payment
            $hasValidPayment = $tenant->hasValidPayment();

            if (!$hasValidPayment) {
                Log::warning("Access denied - No valid payment for tenant: {$tenant->name}");
                
                // Update access log
                $accessLog->update([
                    'access_status' => AccessLog::STATUS_DENIED,
                    'notes' => 'Pembayaran belum lunas',
                ]);

                return response()->json([
                    'success' => true,
                    'access_granted' => false,
                    'message' => 'Silakan selesaikan pembayaran terlebih dahulu',
                    'tenant_name' => $tenant->name,
                ]);
            }

            // Access granted - Update log
            $accessLog->update([
                'access_status' => AccessLog::STATUS_SUCCESS,
                'door_status' => AccessLog::DOOR_UNLOCKED,
                'notes' => 'Akses diterima',
            ]);

            Log::info("Access granted - Tenant: {$tenant->name}");

            return response()->json([
                'success' => true,
                'access_granted' => true,
                'message' => 'Akses diterima. Selamat datang!',
                'tenant_name' => $tenant->name,
                'room_number' => $tenant->room?->room_number,
            ]);

        } catch (\Exception $e) {
            Log::error("Access verification error: " . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'access_granted' => false,
                'message' => 'Terjadi kesalahan sistem',
            ], 500);
        }
    }

    /**
     * Unlock door command
     */
    public function unlock(Request $request)
    {
        try {
            Log::info("Door unlock command received");

            // Send unlock command to IoT device
            $device = DeviceConfig::where('device_type', DeviceConfig::TYPE_DOOR_CONTROLLER)
                ->where('status', DeviceConfig::STATUS_ACTIVE)
                ->first();

            if ($device) {
                $device->unlockDoor();
            }

            return response()->json([
                'success' => true,
                'message' => 'Door unlocked',
            ]);
        } catch (\Exception $e) {
            Log::error("Door unlock error: " . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to unlock door',
            ], 500);
        }
    }

    /**
     * Lock door command
     */
    public function lock(Request $request)
    {
        try {
            Log::info("Door lock command received");

            $device = DeviceConfig::where('device_type', DeviceConfig::TYPE_DOOR_CONTROLLER)
                ->where('status', DeviceConfig::STATUS_ACTIVE)
                ->first();

            if ($device) {
                $device->lockDoor();
            }

            return response()->json([
                'success' => true,
                'message' => 'Door locked',
            ]);
        } catch (\Exception $e) {
            Log::error("Door lock error: " . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to lock door',
            ], 500);
        }
    }

    /**
     * Heartbeat from ESP32
     */
    public function heartbeat(Request $request)
    {
        try {
            $deviceId = $request->device_id ?? 'esp32-door-001';

            // Update device last seen
            $device = DeviceConfig::where('ip_address', $request->ip())->first();
            if ($device) {
                $device->last_online = now();
                $device->status = DeviceConfig::STATUS_ONLINE;
                $device->save();
            }

            return response()->json([
                'success' => true,
                'message' => 'Heartbeat received',
                'server_time' => now()->toIso8601String(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Log access from ESP32
     */
    public function logAccess(Request $request)
    {
        try {
            AccessLog::create([
                'rfid_code' => $request->rfid_code,
                'access_status' => $request->access_status ?? 'unknown',
                'access_method' => $request->access_method ?? 'rfid',
                'door_status' => $request->door_status ?? 'locked',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Access logged',
            ]);
        } catch (\Exception $e) {
            Log::error("Access log error: " . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Presence detection from ultrasonic sensor
     */
    public function presence(Request $request)
    {
        try {
            $detected = $request->detected ?? false;
            $distance = $request->distance ?? 0;

            if ($detected) {
                Log::info("Presence detected at distance: {$distance}cm");
            }

            return response()->json([
                'success' => true,
                'message' => $detected ? 'Presence acknowledged' : 'No presence',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get device configuration
     */
    public function getConfig(Request $request)
    {
        try {
            $device = DeviceConfig::where('device_type', DeviceConfig::TYPE_DOOR_CONTROLLER)
                ->where('status', DeviceConfig::STATUS_ACTIVE)
                ->first();

            if (!$device) {
                return response()->json([
                    'success' => false,
                    'message' => 'No device configured',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'config' => [
                    'device_id' => $device->id,
                    'device_name' => $device->device_name,
                    'door_unlock_duration' => $device->settings['unlock_duration'] ?? 3000,
                    'wifi_ssid' => config('wifi.ssid'),
                    'server_url' => config('app.url'),
                    'server_ip' => request()->getHost(),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}