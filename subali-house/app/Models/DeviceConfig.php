<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DeviceConfig extends Model
{
    use HasFactory;

    protected $fillable = [
        'device_name',
        'device_type',
        'ip_address',
        'port',
        'mac_address',
        'status',
        'last_online',
        'settings',
    ];

    protected $casts = [
        'last_online' => 'datetime',
        'settings' => 'array',
    ];

    /**
     * Device Type Constants
     */
    const TYPE_DOOR_CONTROLLER = 'door_controller';
    const TYPE_CAMERA = 'camera';
    const TYPE_RFID_READER = 'rfid_reader';
    const TYPE_SENSOR = 'sensor';

    /**
     * Status Constants
     */
    const STATUS_ONLINE = 'online';
    const STATUS_OFFLINE = 'offline';
    const STATUS_ACTIVE = 'active';
    const STATUS_INACTIVE = 'inactive';

    /**
     * Check if device is online
     */
    public function isOnline(): bool
    {
        if (!$this->last_online) {
            return false;
        }
        return $this->last_online->diffInMinutes(now()) < 5;
    }

    /**
     * Send command to device
     */
    public function sendCommand(string $command): bool
    {
        // Implementation for sending command to IoT device
        // This would typically use HTTP request or socket connection
        try {
            $client = new \GuzzleHttp\Client();
            $response = $client->post("http://{$this->ip_address}:{$this->port}/command", [
                'json' => ['command' => $command],
                'timeout' => 5,
            ]);
            return $response->getStatusCode() === 200;
        } catch (\Exception $e) {
            \Log::error("Failed to send command to device {$this->device_name}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Unlock door
     */
    public function unlockDoor(int $duration = 5): bool
    {
        $settings = $this->settings ?? [];
        $settings['unlock_duration'] = $duration;
        $this->settings = $settings;
        $this->save();

        return $this->sendCommand('UNLOCK');
    }

    /**
     * Lock door
     */
    public function lockDoor(): bool
    {
        return $this->sendCommand('LOCK');
    }
}