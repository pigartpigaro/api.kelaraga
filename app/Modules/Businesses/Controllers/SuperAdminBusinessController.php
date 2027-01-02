<?php

namespace App\Modules\Businesses\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Businesses\Models\Business;
use App\Shared\Services\UdevBillingService;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SuperAdminBusinessController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly UdevBillingService $udevBillingService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('super-admin');

        $query = Business::with('branches:id,business_id,name,code,is_active,subscription_status,trial_ends_at');

        if ($request->filled('status')) {
            $query->where('subscription_status', $request->status);
        }

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('slug', 'like', "%{$request->search}%")
                    ->orWhere('email', 'like', "%{$request->search}%");
            });
        }

        $businesses = $query->latest()->paginate($request->integer('per_page', 15));

        $businesses->getCollection()->transform(function ($business) {
            return [
                'id' => $business->id,
                'name' => $business->name,
                'slug' => $business->slug,
                'email' => $business->email,
                'phone' => $business->phone,
                'is_active' => $business->is_active,
                'subscription_status' => $business->subscription_status,
                'trial_ends_at' => $business->trial_ends_at?->toISOString(),
                'trial_days_remaining' => $business->getTrialDaysRemaining(),
                'branches_count' => $business->branches?->count() ?? 0,
                'branches' => ($business->branches ?? collect())->map(fn ($b) => [
                    'id' => $b->id,
                    'name' => $b->name,
                    'code' => $b->code,
                    'is_active' => (bool) $b->is_active,
                    'subscription_status' => $b->subscription_status ?? 'trial',
                    'trial_ends_at' => $b->trial_ends_at?->toISOString(),
                    'trial_days_remaining' => $b->getTrialDaysRemaining(),
                ])->values(),
                'udev_sync' => $this->udevBillingService->getSyncStatus($business),
                'created_at' => $business->created_at?->toISOString(),
            ];
        });

        return $this->success($businesses);
    }

    public function updateSubscription(Request $request, int $businessId): JsonResponse
    {
        Gate::authorize('super-admin');

        $business = Business::findOrFail($businessId);

        $validated = $request->validate([
            'subscription_status' => ['required', 'in:trial,active,expired'],
            'trial_ends_at' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // Jika di-set ke active, pastikan is_active true
        if ($validated['subscription_status'] === 'active') {
            $validated['is_active'] = true;
        }

        // Jika di-set ke expired, is_active false
        if ($validated['subscription_status'] === 'expired') {
            $validated['is_active'] = false;
        }

        $business->update($validated);

        return $this->success($business->fresh('branches'), 'Status langganan business berhasil diperbarui.');
    }

    public function extendTrial(Request $request, int $businessId): JsonResponse
    {
        Gate::authorize('super-admin');

        $business = Business::findOrFail($businessId);

        $validated = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $newTrialEndsAt = $business->trial_ends_at && $business->trial_ends_at->isFuture()
            ? $business->trial_ends_at->addDays($validated['days'])
            : now()->addDays($validated['days']);

        $business->update([
            'trial_ends_at' => $newTrialEndsAt,
            'subscription_status' => 'trial',
            'is_active' => true,
        ]);

        // Sinkronkan cabang yang masih trial/expired agar ikut aktif dan terperpanjang
        $business->branches()
            ->where('subscription_status', '!=', 'active')
            ->get()
            ->each(function (BusinessBranch $branch) use ($validated) {
                $branchTrialEndsAt = $branch->trial_ends_at && $branch->trial_ends_at->isFuture()
                    ? $branch->trial_ends_at->copy()->addDays($validated['days'])
                    : now()->addDays($validated['days']);
                $branch->update([
                    'trial_ends_at' => $branchTrialEndsAt,
                    'subscription_status' => 'trial',
                    'is_active' => true,
                ]);
            });

        return $this->success($business->fresh('branches'), "Masa trial diperpanjang {$validated['days']} hari.");
    }

    public function show(int $businessId): JsonResponse
    {
        Gate::authorize('super-admin');

        $business = Business::with([
            'branches:id,business_id,name,code,address,city,phone,is_active,subscription_status,trial_ends_at',
            'businessUsers:id,business_id,user_id,role_id,is_active,joined_at',
            'businessUsers.user:id,name,username,email,phone',
            'businessUsers.role:id,name,slug',
            'staffProfiles:id,business_id,user_id,branch_id,employee_code,position,is_active',
            'staffProfiles.user:id,name,username,email',
            'staffProfiles.branch:id,name,code',
        ])->findOrFail($businessId);

        return $this->success([
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
                'slug' => $business->slug,
                'logo_url' => $business->logo_url,
                'email' => $business->email,
                'phone' => $business->phone,
                'address' => $business->address,
                'timezone' => $business->timezone,
                'currency' => $business->currency,
                'is_active' => $business->is_active,
                'subscription_status' => $business->subscription_status,
                'trial_ends_at' => $business->trial_ends_at?->toISOString(),
                'trial_days_remaining' => $business->getTrialDaysRemaining(),
                'checkin_settings' => $business->checkin_settings,
                'operational_settings' => $business->operational_settings,
                'udev_sync' => $this->udevBillingService->getSyncStatus($business),
                'created_at' => $business->created_at?->toISOString(),
                'updated_at' => $business->updated_at?->toISOString(),
            ],
            'branches' => $business->branches->map(fn ($b) => [
                'id' => $b->id,
                'name' => $b->name,
                'code' => $b->code,
                'address' => $b->address,
                'city' => $b->city,
                'phone' => $b->phone,
                'is_active' => $b->is_active,
                'subscription_status' => $b->subscription_status ?? 'trial',
                'trial_ends_at' => $b->trial_ends_at?->toISOString(),
                'trial_days_remaining' => $b->getTrialDaysRemaining(),
                'is_accessible' => $b->isAccessible(),
            ]),
            'staff' => $business->businessUsers->map(fn ($bu) => [
                'user_id' => $bu->user_id,
                'user_name' => $bu->user?->name,
                'user_email' => $bu->user?->email,
                'user_phone' => $bu->user?->phone,
                'role' => $bu->role?->slug,
                'role_name' => $bu->role?->name,
                'is_active' => $bu->is_active,
                'joined_at' => $bu->joined_at?->toISOString(),
                'staff_profile' => $business->staffProfiles->firstWhere('user_id', $bu->user_id)?->only([
                    'employee_code', 'position', 'branch_id', 'is_active'
                ]),
            ]),
        ]);
    }

    public function update(Request $request, int $businessId): JsonResponse
    {
        Gate::authorize('super-admin');

        $business = Business::findOrFail($businessId);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'currency' => ['sometimes', 'string', 'max:10'],
            'is_active' => ['sometimes', 'boolean'],
            'checkin_settings' => ['nullable', 'array'],
            'operational_settings' => ['nullable', 'array'],
        ]);

        $business->update($validated);

        return $this->success($business->fresh('branches'), 'Profil business berhasil diperbarui.');
    }

    public function toggleActive(Request $request, int $businessId): JsonResponse
    {
        Gate::authorize('super-admin');

        $business = Business::findOrFail($businessId);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        // Jika aktifkan, pastikan subscription_status tidak expired
        if ($validated['is_active'] && $business->subscription_status === 'expired') {
            $business->update([
                'is_active' => true,
                'subscription_status' => 'active',
            ]);
        } else {
            $business->update(['is_active' => $validated['is_active']]);
        }

        return $this->success($business->fresh('branches'), 'Status aktif business berhasil diperbarui.');
    }

    public function toggleBranchActive(Request $request, int $businessId, int $branchId): JsonResponse
    {
        Gate::authorize('super-admin');

        $branch = BusinessBranch::where('business_id', $businessId)->findOrFail($branchId);
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        if ($validated['is_active'] && $branch->subscription_status === 'expired') {
            $branch->update([
                'is_active' => true,
                'subscription_status' => 'active',
            ]);
        } else {
            $branch->update(['is_active' => $validated['is_active']]);
        }

        return $this->success($branch->fresh(), 'Status aktif cabang berhasil diperbarui.');
    }

    public function updateBranchSubscription(Request $request, int $businessId, int $branchId): JsonResponse
    {
        Gate::authorize('super-admin');

        $branch = BusinessBranch::where('business_id', $businessId)->findOrFail($branchId);
        $validated = $request->validate([
            'subscription_status' => ['required', 'in:trial,active,expired'],
            'trial_ends_at' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($validated['subscription_status'] === 'active') {
            $validated['is_active'] = true;
        }
        if ($validated['subscription_status'] === 'expired') {
            $validated['is_active'] = false;
        }

        $branch->update($validated);

        return $this->success($branch->fresh(), 'Status langganan cabang berhasil diperbarui.');
    }

    public function extendBranchTrial(Request $request, int $businessId, int $branchId): JsonResponse
    {
        Gate::authorize('super-admin');

        $branch = BusinessBranch::where('business_id', $businessId)->findOrFail($branchId);
        $validated = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $newTrialEndsAt = $branch->trial_ends_at && $branch->trial_ends_at->isFuture()
            ? $branch->trial_ends_at->addDays($validated['days'])
            : now()->addDays($validated['days']);

        $branch->update([
            'trial_ends_at' => $newTrialEndsAt,
            'subscription_status' => 'trial',
            'is_active' => true,
        ]);

        $business = Business::find($businessId);
        if ($business && $business->subscription_status !== 'active') {
            if (! $business->trial_ends_at || $newTrialEndsAt->gt($business->trial_ends_at)) {
                $business->update([
                    'trial_ends_at' => $newTrialEndsAt,
                    'subscription_status' => 'trial',
                    'is_active' => true,
                ]);
            }
        }

        return $this->success($branch->fresh(), "Masa trial cabang diperpanjang {$validated['days']} hari.");
    }

    public function destroy(int $businessId): JsonResponse
    {
        Gate::authorize('super-admin');

        $business = Business::findOrFail($businessId);
        $business->delete(); // Soft delete

        return $this->success(null, 'Business berhasil dihapus (soft delete).');
    }

    public function syncUdev(int $businessId): JsonResponse
    {
        Gate::authorize('super-admin');

        $business = Business::findOrFail($businessId);
        $result = $this->udevBillingService->syncTenant($business);
        $syncStatus = $this->udevBillingService->getSyncStatus($business->fresh());

        if (! $result['synced']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
                'data' => [
                    'udev_sync' => $syncStatus,
                ],
            ], $result['http_status'] && $result['http_status'] >= 400 ? 422 : 502);
        }

        return $this->success([
            'udev_sync' => $syncStatus,
        ], 'Usaha berhasil disinkronkan ke UDEV.');
    }

    public function getStats(): JsonResponse
    {
        Gate::authorize('super-admin');

        $stats = [
            'total' => Business::count(),
            'by_subscription_status' => Business::selectRaw('subscription_status, count(*) as count')
                ->groupBy('subscription_status')
                ->pluck('count', 'subscription_status')
                ->toArray(),
            'by_active' => Business::selectRaw('is_active, count(*) as count')
                ->groupBy('is_active')
                ->pluck('count', 'is_active')
                ->toArray(),
            'trial_expiring_soon' => Business::where('subscription_status', 'trial')
                ->where('trial_ends_at', '<=', now()->addDays(7))
                ->where('trial_ends_at', '>', now())
                ->count(),
            'trial_expired' => Business::where('subscription_status', 'trial')
                ->where('trial_ends_at', '<', now())
                ->count(),
        ];

        return $this->success($stats);
    }
}