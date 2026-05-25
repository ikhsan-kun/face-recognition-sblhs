<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\Booking;
use App\Services\DeepFaceService;
use App\Services\AccessControlService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class FaceController extends Controller
{
    protected DeepFaceService $deepFace;
    protected AccessControlService $accessControl;

    public function __construct(
        DeepFaceService $deepFace,
        AccessControlService $accessControl
    ) {
        $this->deepFace = $deepFace;
        $this->accessControl = $accessControl;
    }

    /**
     * Display face registration page
     */
    public function register()
    {
        $user = Auth::user();
        $tenant = Tenant::where('email', $user->email)->first();

        if (!$tenant) {
            return redirect()->route('home')
                ->with('error', 'Data penghuni tidak ditemukan.');
        }

        $hasRegisteredFace = !empty($tenant->face_encoding);
        $hasValidPayment = $tenant->hasValidPayment();

        return view('frontend.face.register', compact(
            'tenant',
            'hasRegisteredFace',
            'hasValidPayment'
        ));
    }

    /**
     * Store face data
     */
    public function storeFace(Request $request)
    {
        $validated = $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg|max:2048',
        ]);

        try {
            $user = Auth::user();
            $tenant = Tenant::where('email', $user->email)->first();

            if (!$tenant) {
                return redirect()->back()
                    ->with('error', 'Data penghuni tidak ditemukan.');
            }

            // Check if tenant has valid payment before registering face
            if (!$tenant->hasValidPayment()) {
                return redirect()->back()
                    ->with('error', 'Anda harus menyelesaikan pembayaran terlebih dahulu sebelum mendaftarkan wajah.');
            }

            // Register face using DeepFace
            $result = $this->deepFace->registerFace($tenant, $request->file('photo'));

            if ($result['success']) {
                Log::info("Face registered for tenant: {$tenant->name}");
                
                return redirect()->route('profile')
                    ->with('success', 'Wajah berhasil terdaftar! Sekarang Anda bisa mengakses pintu dengan wajah.');
            }

            return redirect()->back()
                ->with('error', $result['message']);

        } catch (\Exception $e) {
            Log::error("Face registration error: " . $e->getMessage());
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan saat mendaftarkan wajah: ' . $e->getMessage());
        }
    }

    /**
     * Verify face
     */
    public function verify(Request $request)
    {
        $validated = $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg|max:2048',
        ]);

        try {
            $result = $this->accessControl->verifyByFace($request->file('photo'));

            return response()->json($result);
        } catch (\Exception $e) {
            Log::error("Face verification error: " . $e->getMessage());
            return response()->json([
                'success' => false,
                'verified' => false,
                'message' => 'Terjadi kesalahan saat verifikasi wajah.',
            ], 500);
        }
    }

    /**
     * Display face verification page
     */
    public function verifyPage()
    {
        return view('frontend.face.verify');
    }

    /**
     * Capture face from webcam
     */
    public function capture(Request $request)
    {
        $validated = $request->validate([
            'image' => 'required|string',
        ]);

        try {
            // Decode base64 image
            $imageData = $request->image;
            if (preg_match('/^data:image\/(\w+);base64,/', $imageData)) {
                $imageData = substr($imageData, strpos($imageData, ',') + 1);
            }
            $imageData = base64_decode($imageData);

            if (!$imageData) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid image data',
                ], 400);
            }

            // Save temporary image
            $tempFile = tempnam(sys_get_temp_dir(), 'face_') . '.jpg';
            file_put_contents($tempFile, $imageData);

            // Create uploaded file instance
            $uploadedFile = new \Illuminate\Http\UploadedFile(
                $tempFile,
                'capture.jpg',
                'image/jpeg',
                null,
                true
            );

            // Verify face
            $result = $this->accessControl->verifyByFace($uploadedFile);

            // Clean up temp file
            @unlink($tempFile);

            return response()->json($result);

        } catch (\Exception $e) {
            Log::error("Face capture error: " . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat memproses wajah.',
            ], 500);
        }
    }

    // ==================== ADMIN METHODS ====================

    /**
     * Display all registered faces (Admin)
     */
    public function index(Request $request)
    {
        $query = Tenant::whereNotNull('face_encoding')
            ->where('status', Tenant::STATUS_ACTIVE);

        // Search
        if ($request->has('search') && $request->search) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                    ->orWhere('email', 'like', '%' . $request->search . '%');
            });
        }

        $tenants = $query->with('room')->orderBy('name')->paginate(20);

        return view('admin.faces.index', compact('tenants'));
    }

    /**
     * Manage face for specific tenant (Admin)
     */
    public function manage(Tenant $tenant)
    {
        $tenant->load('room', 'bookings.currentBooking');
        $accessLogs = $tenant->accessLogs()
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        return view('admin.faces.manage', compact('tenant', 'accessLogs'));
    }

    /**
     * Retrain/Update face for tenant (Admin)
     */
    public function retrain(Request $request, Tenant $tenant)
    {
        $validated = $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg|max:2048',
        ]);

        try {
            // Delete old photo if exists
            if ($tenant->photo && Storage::disk('public')->exists($tenant->photo)) {
                Storage::disk('public')->delete($tenant->photo);
            }

            // Register new face
            $result = $this->deepFace->registerFace($tenant, $request->file('photo'));

            if ($result['success']) {
                Log::info("Face retrained for tenant: {$tenant->name}");
                
                return redirect()->back()
                    ->with('success', 'Wajah berhasil diperbarui!');
            }

            return redirect()->back()
                ->with('error', $result['message']);

        } catch (\Exception $e) {
            Log::error("Face retrain error: " . $e->getMessage());
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    /**
     * Delete face for tenant (Admin)
     */
    public function destroyFace(Tenant $tenant)
    {
        try {
            // Delete photo file
            if ($tenant->photo && Storage::disk('public')->exists($tenant->photo)) {
                Storage::disk('public')->delete($tenant->photo);
            }

            // Clear face encoding
            $tenant->update([
                'face_encoding' => null,
                'photo' => null,
            ]);

            Log::info("Face deleted for tenant: {$tenant->name}");

            return redirect()->back()
                ->with('success', 'Data wajah berhasil dihapus.');

        } catch (\Exception $e) {
            Log::error("Face delete error: " . $e->getMessage());
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    /**
     * Test face recognition (Admin)
     */
    public function testRecognition(Request $request)
    {
        $validated = $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg|max:2048',
        ]);

        try {
            $result = $this->deepFace->findMatchingTenant($request->file('photo'));

            return response()->json($result);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Detect face in image (Admin)
     */
    public function detectFace(Request $request)
    {
        $validated = $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg|max:2048',
        ]);

        try {
            $result = $this->deepFace->detectFace($request->file('photo'));

            return response()->json($result);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }
}