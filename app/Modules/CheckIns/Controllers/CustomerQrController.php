<?php

namespace App\Modules\CheckIns\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CheckIns\Models\CheckIn;
use App\Modules\CheckIns\Models\CustomerQrCode;
use App\Modules\CheckIns\Services\CheckInService;
use App\Modules\Customers\Models\Customer;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerQrController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly CheckInService $checkInService)
    {
    }

    public function myQr(Request $request): JsonResponse
    {
        $customer = $this->resolveCustomer($request);
        $qr = $customer->activeQrCode;

        if (! $qr) {
            $qr = CustomerQrCode::create([
                'customer_id' => $customer->id,
                'token' => bin2hex(random_bytes(24)),
                'is_active' => true,
                'issued_at' => now(),
            ]);
        }

        return $this->success([
            'customer' => $customer->only(['id', 'full_name', 'phone']),
            'qr' => $qr,
        ]);
    }

    public function regenerateQr(Request $request): JsonResponse
    {
        $customer = $this->resolveCustomer($request);
        $qr = $this->checkInService->regenerateCustomerQr($customer);

        return $this->success($qr, 'QR Code pribadi berhasil diterbitkan ulang.');
    }

    public function scanBranch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'qr_token' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'membership_id' => ['nullable', 'integer'],
            'skip_membership' => ['nullable', 'boolean'],
        ]);

        $result = $this->checkInService->scanBranchQrByCustomer(
            user: $request->user(),
            token: $validated['qr_token'],
            notes: $validated['notes'] ?? null,
            membershipId: $validated['membership_id'] ?? null,
            skipMembership: (bool) ($validated['skip_membership'] ?? false)
        );

        if (is_array($result) && ($result['requires_membership_selection'] ?? false)) {
            return $this->success($result, 'Silakan pilih paket membership untuk check-in.');
        }

        return $this->created($result, 'Check-in mandiri berhasil dicatat.');
    }

    public function history(Request $request): JsonResponse
    {
        $customer = $this->resolveCustomer($request);
        $this->checkInService->expireStaleCheckIns(null, $customer->id);
        $items = CheckIn::with(['business:id,name,slug', 'branch:id,name,code', 'membership.package:id,name,package_type'])
            ->where('customer_id', $customer->id)
            ->orderByDesc('checked_in_at')
            ->paginate($request->integer('per_page', 15));

        return $this->success($items);
    }

    private function resolveCustomer(Request $request): Customer
    {
        $user = $request->user();

        return $user->customer ?? Customer::create([
            'user_id' => $user->id,
            'full_name' => $user->name,
            'phone' => $user->phone,
        ]);
    }
}
