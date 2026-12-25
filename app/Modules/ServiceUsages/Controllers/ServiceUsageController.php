<?php

namespace App\Modules\ServiceUsages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Memberships\Models\Membership;
use App\Modules\Memberships\Services\MembershipService;
use App\Modules\Services\Models\Service;
use App\Modules\ServiceUsages\Models\ServiceUsage;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ServiceUsageController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly BusinessContext $context,
        private readonly MembershipService $membershipService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = ServiceUsage::with(['customer:id,full_name', 'service:id,name', 'sport:id,name,color', 'branch:id,name', 'resource:id,name'])
            ->where('business_id', $this->context->businessId());

        if ($branchId = ($this->context->branchId() ?? $request->integer('branch_id'))) {
            $query->where('branch_id', $branchId);
        }
        if ($sportId = $request->integer('sport_id')) {
            $query->where('sport_id', $sportId);
        }

        return $this->success($query->orderByDesc('used_at')->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'customer_id' => ['required', 'integer'],
            'service_id' => ['required', 'integer'],
            'resource_id' => ['nullable', 'integer'],
            'booking_id' => ['nullable', 'integer'],
            'transaction_id' => ['nullable', 'integer'],
            'membership_id' => ['nullable', 'integer'],
            'check_in_id' => ['nullable', 'integer'],
            'quantity' => ['integer', 'min:1'],
            'notes' => ['nullable', 'string'],
        ]);

        $businessId = $this->context->businessId();
        $business = \App\Modules\Businesses\Models\Business::findOrFail($businessId);

        // Cek trial/accessibility business
        if (! $business->isAccessible()) {
            $message = $business->subscription_status === 'expired'
                ? 'Masa trial tempat usaha ini telah berakhir. Silakan hubungi manajemen untuk info langganan.'
                : 'Tempat usaha ini sedang tidak tersedia.';

            return $this->error($message, 403, [
                'subscription_status' => $business->subscription_status,
                'trial_ends_at' => $business->trial_ends_at?->toISOString(),
                'trial_days_remaining' => $business->getTrialDaysRemaining(),
            ]);
        }

        $branchId = $this->context->branchId() ?? ($validated['branch_id'] ?? null);
        if (! $branchId) {
            return $this->error('Cabang wajib dipilih.', 422);
        }

        $service = Service::with('sport')->where('business_id', $businessId)->findOrFail($validated['service_id']);

        $usage = DB::transaction(function () use ($validated, $businessId, $branchId, $service, $request) {
            $usage = ServiceUsage::create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'customer_id' => $validated['customer_id'],
                'service_id' => $service->id,
                'sport_id' => $service->sport_id,
                'sport_name' => $service->sport?->name ?? 'General',
                'resource_id' => $validated['resource_id'] ?? null,
                'booking_id' => $validated['booking_id'] ?? null,
                'transaction_id' => $validated['transaction_id'] ?? null,
                'membership_id' => $validated['membership_id'] ?? null,
                'check_in_id' => $validated['check_in_id'] ?? null,
                'used_at' => now(),
                'quantity' => $validated['quantity'] ?? 1,
                'status' => 'completed',
                'recorded_by' => $request->user()->id,
                'notes' => $validated['notes'] ?? null,
            ]);

            if (! empty($validated['membership_id'])) {
                $membership = Membership::where('business_id', $businessId)->findOrFail($validated['membership_id']);
                $this->membershipService->consumeSession(
                    membership: $membership,
                    serviceId: $service->id,
                    sessions: $validated['quantity'] ?? 1,
                    serviceUsageId: $usage->id,
                    notes: $validated['notes'] ?? null
                );
            }

            return $usage->load(['customer:id,full_name', 'service:id,name', 'sport:id,name', 'branch:id,name']);
        });

        return $this->created($usage, 'Penggunaan layanan berhasil dicatat.');
    }
}
