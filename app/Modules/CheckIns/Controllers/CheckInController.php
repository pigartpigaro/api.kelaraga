<?php

namespace App\Modules\CheckIns\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CheckIns\Models\CheckIn;
use App\Modules\CheckIns\Services\CheckInService;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckInController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly CheckInService $checkInService,
        private readonly BusinessContext $context
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $this->checkInService->expireStaleCheckIns($this->context->businessId());

        $query = CheckIn::with(['customer:id,full_name,phone', 'branch:id,name,code', 'verifier:id,name', 'membership.package:id,name,package_type'])
            ->where('business_id', $this->context->businessId());

        if ($branchId = ($this->context->branchId() ?? $request->integer('branch_id'))) {
            $query->where('branch_id', $branchId);
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($search = $request->string('search')->toString()) {
            $query->whereHas('customer', fn ($q) => $q->where('full_name', 'like', "%{$search}%"));
        }

        $items = $query->orderByDesc('checked_in_at')->paginate($request->integer('per_page', 15));

        return $this->success($items);
    }

    public function scanCustomer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'qr_token' => ['required', 'string', 'max:100'],
            'branch_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
            'membership_id' => ['nullable', 'integer'],
            'skip_membership' => ['nullable', 'boolean'],
        ]);

        $result = $this->checkInService->scanCustomerQrByStaff(
            token: $validated['qr_token'],
            requestedBranchId: $validated['branch_id'] ?? null,
            staffUserId: $request->user()->id,
            notes: $validated['notes'] ?? null,
            membershipId: $validated['membership_id'] ?? null,
            skipMembership: (bool) ($validated['skip_membership'] ?? false)
        );

        if (is_array($result) && ($result['requires_booking_payment'] ?? false)) {
            return $this->success($result, 'Reservasi ditemukan. Silakan proses pembayaran tagihan.');
        }

        if (is_array($result) && ($result['requires_membership_selection'] ?? false)) {
            return $this->success($result, 'Silakan pilih paket membership untuk check-in.');
        }

        return $this->created($result, 'Check-in pelanggan berhasil dicatat.');
    }

    public function checkOut(Request $request, int $id): JsonResponse
    {
        $query = CheckIn::where('business_id', $this->context->businessId())->where('id', $id);
        if ($branchId = $this->context->branchId()) {
            $query->where('branch_id', $branchId);
        }

        $checkIn = $query->firstOrFail();
        $updated = $this->checkInService->checkOut($checkIn, $request->user()->id);

        return $this->success($updated, 'Check-out berhasil dicatat.');
    }
}
