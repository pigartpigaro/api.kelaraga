<?php

namespace App\Modules\Branches\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\CheckIns\Services\CheckInService;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly BusinessContext $context,
        private readonly CheckInService $checkInService
    ) {
    }

    public function index(): JsonResponse
    {
        $query = BusinessBranch::with('activeQrCode')
            ->where('business_id', $this->context->businessId());

        if ($branchId = $this->context->branchId()) {
            $query->where('id', $branchId);
        }

        return $this->success($query->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'operational_hours' => ['nullable', 'array'],
            'is_active' => ['boolean'],
        ]);

        $branch = BusinessBranch::create([
            ...$validated,
            'business_id' => $this->context->businessId(),
            'is_active' => true,
            'trial_ends_at' => now()->addDays(3),
            'subscription_status' => 'trial',
        ]);

        $this->checkInService->rotateBranchQr($branch, 'QR ' . $branch->name);

        return $this->created($branch->load('activeQrCode'), 'Cabang berhasil ditambahkan.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $branch = BusinessBranch::where('business_id', $this->context->businessId())->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'operational_hours' => ['nullable', 'array'],
            'is_active' => ['boolean'],
        ]);

        $branch->update($validated);

        return $this->success($branch->fresh('activeQrCode'), 'Cabang berhasil diperbarui.');
    }

    public function rotateQr(Request $request, int $id): JsonResponse
    {
        $branch = BusinessBranch::where('business_id', $this->context->businessId())->findOrFail($id);
        $label = $request->string('label')->toString() ?: ('QR ' . $branch->name);
        $qr = $this->checkInService->rotateBranchQr($branch, $label);

        return $this->success($qr, 'QR Code cabang berhasil dirotasi.');
    }

    // ============ Super Admin Methods ============

    public function indexForSuperAdmin(Request $request, int $businessId): JsonResponse
    {
        $query = BusinessBranch::with('activeQrCode')
            ->where('business_id', $businessId);

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('code', 'like', "%{$request->search}%")
                    ->orWhere('city', 'like', "%{$request->search}%");
            });
        }

        $branches = $query->orderBy('name')->paginate($request->integer('per_page', 15));

        return $this->success($branches);
    }

    public function storeForSuperAdmin(Request $request, int $businessId): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'operational_hours' => ['nullable', 'array'],
            'is_active' => ['boolean'],
        ]);

        $branch = BusinessBranch::create([
            ...$validated,
            'business_id' => $businessId,
            'is_active' => true,
            'trial_ends_at' => now()->addDays(3),
            'subscription_status' => 'trial',
        ]);

        $this->checkInService->rotateBranchQr($branch, 'QR ' . $branch->name);

        return $this->created($branch->load('activeQrCode'), 'Cabang berhasil ditambahkan.');
    }

    public function updateForSuperAdmin(Request $request, int $businessId, int $branchId): JsonResponse
    {
        $branch = BusinessBranch::where('business_id', $businessId)->findOrFail($branchId);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'operational_hours' => ['nullable', 'array'],
            'is_active' => ['boolean'],
        ]);

        $branch->update($validated);

        return $this->success($branch->fresh('activeQrCode'), 'Cabang berhasil diperbarui.');
    }

    public function destroyForSuperAdmin(int $businessId, int $branchId): JsonResponse
    {
        $branch = BusinessBranch::where('business_id', $businessId)->findOrFail($branchId);
        $branch->delete(); // Soft delete

        return $this->success(null, 'Cabang berhasil dihapus.');
    }

    public function rotateQrForSuperAdmin(Request $request, int $businessId, int $branchId): JsonResponse
    {
        $branch = BusinessBranch::where('business_id', $businessId)->findOrFail($branchId);
        $label = $request->string('label')->toString() ?: ('QR ' . $branch->name);
        $qr = $this->checkInService->rotateBranchQr($branch, $label);

        return $this->success($qr, 'QR Code cabang berhasil dirotasi.');
    }
}
