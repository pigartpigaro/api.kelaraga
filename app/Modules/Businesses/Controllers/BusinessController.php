<?php

namespace App\Modules\Businesses\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Businesses\Models\Business;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BusinessController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function show(): JsonResponse
    {
        $business = Business::with('branches')->findOrFail($this->context->businessId());

        return $this->success($business);
    }

    public function update(Request $request): JsonResponse
    {
        $business = Business::findOrFail($this->context->businessId());

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'logo_url' => ['nullable', 'string', 'max:255'],
            'checkin_settings' => ['nullable', 'array'],
            'operational_settings' => ['nullable', 'array'],
        ]);

        $business->update($validated);

        return $this->success($business->fresh('branches'), 'Profil business berhasil diperbarui.');
    }

    public function uploadLogo(Request $request): JsonResponse
    {
        $request->validate([
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $business = Business::findOrFail($this->context->businessId());
        $dir = public_path('uploads/logos');
        File::ensureDirectoryExists($dir);

        $this->removeLocalLogo($business->logo_url);

        $file = $request->file('logo');
        $filename = 'biz_' . $business->id . '_' . time() . '.' . $file->getClientOriginalExtension();
        $file->move($dir, $filename);

        $business->update(['logo_url' => $request->getSchemeAndHttpHost() . '/api/logos/' . $filename]);

        return $this->success($business->fresh('branches'), 'Logo usaha berhasil diperbarui.');
    }

    public function serveLogo(string $filename): BinaryFileResponse
    {
        $path = public_path('uploads/logos/' . basename($filename));
        if (! File::exists($path)) {
            abort(404);
        }

        return response()->file($path);
    }

    public function deleteLogo(): JsonResponse
    {
        $business = Business::findOrFail($this->context->businessId());
        $this->removeLocalLogo($business->logo_url);
        $business->update(['logo_url' => null]);

        return $this->success($business->fresh('branches'), 'Logo usaha berhasil dihapus.');
    }

    private function removeLocalLogo(?string $logoUrl): void
    {
        if (! $logoUrl) {
            return;
        }
        $path = parse_url($logoUrl, PHP_URL_PATH);
        if ($path && (str_starts_with($path, '/uploads/logos/') || str_starts_with($path, '/api/logos/'))) {
            $fullPath = public_path('uploads/logos/' . basename($path));
            if (File::exists($fullPath)) {
                File::delete($fullPath);
            }
        }
    }
}
