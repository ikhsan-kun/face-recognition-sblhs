<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class DeepFaceService
{
    private string $modelName = 'VGG-Face';
    private string $detectorBackend = 'opencv';
    private string $distanceMetric = 'cosine';
    private float $threshold = 0.4;

    /**
     * Register face for tenant
     */
    public function registerFace(Tenant $tenant, $imageFile): array
    {
        try {
            // Validate image
            if (!$imageFile || !$imageFile->isValid()) {
                return [
                    'success' => false,
                    'message' => 'Invalid image file',
                ];
            }

            // Store the image
            $path = $imageFile->store('faces', 'public');
            $fullPath = Storage::disk('public')->path($path);

            // Extract face encoding using DeepFace
            $representation = $this->extractFaceRepresentation($fullPath);

            if (!$representation) {
                // Clean up uploaded file
                Storage::disk('public')->delete($path);
                return [
                    'success' => false,
                    'message' => 'No face detected in the image. Please use a clear photo.',
                ];
            }

            // Save face encoding to tenant
            $tenant->face_encoding = json_encode($representation);
            $tenant->photo = $path;
            $tenant->save();

            return [
                'success' => true,
                'message' => 'Face registered successfully',
                'path' => $path,
            ];
        } catch (\Exception $e) {
            Log::error('DeepFace registration error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error registering face: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Verify face from image
     */
    public function verifyFace(Tenant $tenant, $imageFile): array
    {
        try {
            // Check if tenant has registered face
            if (!$tenant->face_encoding) {
                return [
                    'success' => false,
                    'verified' => false,
                    'message' => 'Tenant has not registered face yet',
                ];
            }

            // Store uploaded image temporarily
            $tempPath = $imageFile->store('temp', 'public');
            $fullTempPath = Storage::disk('public')->path($tempPath);

            // Get stored face image path
            $storedFacePath = Storage::disk('public')->path($tenant->photo);

            // Verify using DeepFace
            $result = $this->compareFaces($storedFacePath, $fullTempPath);

            // Clean up temp file
            Storage::disk('public')->delete($tempPath);

            return [
                'success' => true,
                'verified' => $result['verified'],
                'distance' => $result['distance'] ?? null,
                'threshold' => $this->threshold,
                'message' => $result['verified']
                    ? 'Face verified successfully'
                    : 'Face does not match registered face',
            ];
        } catch (\Exception $e) {
            Log::error('DeepFace verification error: ' . $e->getMessage());
            return [
                'success' => false,
                'verified' => false,
                'message' => 'Error verifying face: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Find matching tenant by face
     */
    public function findMatchingTenant($imageFile): array
    {
        try {
            // Store uploaded image temporarily
            $tempPath = $imageFile->store('temp', 'public');
            $fullTempPath = Storage::disk('public')->path($tempPath);

            // Get all tenants with registered faces
            $tenants = Tenant::whereNotNull('face_encoding')
                ->where('status', 'active')
                ->get();

            if ($tenants->isEmpty()) {
                Storage::disk('public')->delete($tempPath);
                return [
                    'success' => false,
                    'found' => false,
                    'message' => 'No registered faces in the system',
                ];
            }

            $bestMatch = null;
            $bestDistance = PHP_INT_MAX;

            foreach ($tenants as $tenant) {
                $storedFacePath = Storage::disk('public')->path($tenant->photo);

                if (!file_exists($storedFacePath)) {
                    continue;
                }

                $result = $this->compareFaces($storedFacePath, $fullTempPath);

                if ($result['verified'] && $result['distance'] < $bestDistance) {
                    $bestDistance = $result['distance'];
                    $bestMatch = $tenant;
                }
            }

            // Clean up temp file
            Storage::disk('public')->delete($tempPath);

            if ($bestMatch) {
                return [
                    'success' => true,
                    'found' => true,
                    'tenant' => $bestMatch,
                    'distance' => $bestDistance,
                    'message' => 'Matching tenant found',
                ];
            }

            return [
                'success' => true,
                'found' => false,
                'message' => 'No matching face found',
            ];
        } catch (\Exception $e) {
            Log::error('DeepFace find matching tenant error: ' . $e->getMessage());
            return [
                'success' => false,
                'found' => false,
                'message' => 'Error finding matching tenant: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Extract face representation
     */
    private function extractFaceRepresentation(string $imagePath): ?array
    {
        try {
            // Load DeepFace
            require_once base_path('vendor' . DIRECTORY_SEPARATOR . 'sasindunantha' . DIRECTORY_SEPARATOR . 'deepface-php' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'DeepFace.php');

            $representation = \Sasindu\DeepFace::represent(
                $imagePath,
                $this->modelName,
                $this->detectorBackend
            );

            return $representation;
        } catch (\Exception $e) {
            Log::error('Face representation extraction error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Compare two faces
     */
    private function compareFaces(string $image1, string $image2): array
    {
        try {
            require_once base_path('vendor' . DIRECTORY_SEPARATOR . 'sasindunantha' . DIRECTORY_SEPARATOR . 'deepface-php' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'DeepFace.php');

            $result = \Sasindu\DeepFace::verify(
                $image1,
                $image2,
                $this->modelName,
                $this->detectorBackend,
                $this->distanceMetric
            );

            return [
                'verified' => $result['verified'] ?? false,
                'distance' => $result['distance'] ?? null,
            ];
        } catch (\Exception $e) {
            Log::error('Face comparison error: ' . $e->getMessage());
            return [
                'verified' => false,
                'distance' => null,
            ];
        }
    }

    /**
     * Detect face in image
     */
    public function detectFace($imageFile): array
    {
        try {
            $tempPath = $imageFile->store('temp', 'public');
            $fullTempPath = Storage::disk('public')->path($tempPath);

            require_once base_path('vendor' . DIRECTORY_SEPARATOR . 'sasindunantha' . DIRECTORY_SEPARATOR . 'deepface-php' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'DeepFace.php');

            $result = \Sasindu\DeepFace::detectFace(
                $fullTempPath,
                $this->detectorBackend
            );

            Storage::disk('public')->delete($tempPath);

            return [
                'success' => true,
                'detected' => !empty($result),
                'face_count' => count($result ?? []),
                'message' => !empty($result) ? 'Face detected' : 'No face detected',
            ];
        } catch (\Exception $e) {
            Log::error('Face detection error: ' . $e->getMessage());
            return [
                'success' => false,
                'detected' => false,
                'message' => 'Error detecting face: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Get threshold
     */
    public function getThreshold(): float
    {
        return $this->threshold;
    }

    /**
     * Set threshold
     */
    public function setThreshold(float $threshold): void
    {
        $this->threshold = $threshold;
    }
}