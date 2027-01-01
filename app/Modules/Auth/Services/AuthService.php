<?php

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Businesses\Models\Business;
use App\Modules\Businesses\Models\BusinessUser;
use App\Modules\CheckIns\Models\BranchQrCode;
use App\Modules\Staff\Models\Role;
use App\Modules\Staff\Models\Staff;
use App\Shared\Services\UdevBillingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(
        private readonly UdevBillingService $udevBillingService,
    ) {
    }

    public function register(array $data): array
    {
        [$user, $business, $token] = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'],
                'phone' => $data['business_phone'],
                'password' => Hash::make($data['password']),
                'is_super_admin' => false,
                'is_active' => true,
            ]);

            $slug = Str::slug($data['business_name']) . '-' . Str::lower(Str::random(4));
            $business = Business::create([
                'name' => $data['business_name'],
                'slug' => $slug,
                'email' => $data['email'],
                'phone' => $data['business_phone'],
                'address' => $data['business_address'],
                'checkin_settings' => [
                    'cooldown_minutes' => 60,
                    'allow_customer_scan' => true,
                    'allow_staff_scan' => true,
                ],
                'is_active' => true,
                'trial_ends_at' => now()->addDays(3),
                'subscription_status' => 'trial',
            ]);

            $branch = BusinessBranch::create([
                'business_id' => $business->id,
                'name' => 'Cabang Utama',
                'code' => 'MAIN',
                'phone' => $data['business_phone'],
                'address' => $data['business_address'],
                'is_active' => true,
                'trial_ends_at' => now()->addDays(3),
                'subscription_status' => 'trial',
            ]);

            BranchQrCode::create([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'token' => bin2hex(random_bytes(24)),
                'label' => 'QR Cabang Utama',
                'is_active' => true,
                'rotated_at' => now(),
            ]);

            $ownerRole = Role::where('slug', 'business_owner')->whereNull('business_id')->firstOrFail();

            BusinessUser::create([
                'business_id' => $business->id,
                'user_id' => $user->id,
                'role_id' => $ownerRole->id,
                'is_active' => true,
                'joined_at' => now(),
            ]);

            Staff::create([
                'business_id' => $business->id,
                'user_id' => $user->id,
                'branch_id' => null,
                'employee_code' => 'OWN-01',
                'position' => 'Owner',
                'is_active' => true,
            ]);

            $token = $user->createToken($data['device_name'] ?? 'kelaraga-app')->plainTextToken;

            return [$user, $business, $token];
        });

        $this->udevBillingService->syncTenant($business, $user);

        return [
            'token' => $token,
            'user' => $this->buildUserPayload($user),
        ];
    }

    public function login(array $data): array
    {
        $user = User::where('username', $data['username'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'username' => ['Username atau password tidak sesuai.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'username' => ['Akun Anda sedang dinonaktifkan.'],
            ]);
        }

        $token = $user->createToken($data['device_name'] ?? 'kelaraga-app')->plainTextToken;

        return [
            'token' => $token,
            'user' => $this->buildUserPayload($user),
        ];
    }

    public function buildUserPayload(User $user): array
    {
        $user->load([
            'customer.activeQrCode',
            'customer.businessCustomers.business:id,name,slug,logo_url,is_active,subscription_status,trial_ends_at',
            'businessUsers.business.branches:id,business_id,name,code,is_active,subscription_status,trial_ends_at',
            'businessUsers.role.permissions:id,slug',
            'staffProfiles:id,business_id,user_id,branch_id,position',
        ]);

        $staffBusinesses = $user->businessUsers
            ->where('is_active', true)
            ->map(function ($bu) use ($user) {
                $staff = $user->staffProfiles->firstWhere('business_id', $bu->business_id);
                return [
                    'business_id' => $bu->business_id,
                    'business_name' => $bu->business?->name,
                    'slug' => $bu->business?->slug,
                    'logo_url' => $bu->business?->logo_url,
                    'role' => $bu->role?->slug,
                    'role_name' => $bu->role?->name,
                    'permissions' => $bu->role?->permissions->pluck('slug')->values() ?? [],
                    'assigned_branch_id' => $staff?->branch_id,
                    'branches' => ($bu->business?->branches ?? collect())->map(fn ($br) => [
                        'id' => $br->id,
                        'business_id' => $br->business_id,
                        'name' => $br->name,
                        'code' => $br->code,
                        'is_active' => (bool) $br->is_active,
                        'subscription_status' => $br->subscription_status ?? 'trial',
                        'trial_ends_at' => $br->trial_ends_at?->toISOString(),
                        'trial_days_remaining' => $br->getTrialDaysRemaining(),
                        'is_accessible' => $br->isAccessible(),
                    ])->values(),
                    'is_active' => (bool) ($bu->business?->is_active ?? false),
                    'subscription_status' => $bu->business?->subscription_status ?? 'trial',
                    'trial_ends_at' => $bu->business?->trial_ends_at?->toISOString(),
                    'trial_days_remaining' => $bu->business?->getTrialDaysRemaining() ?? 0,
                    'is_accessible' => $bu->business?->isAccessible() ?? false,
                ];
            })
            ->values();

        if ($user->is_super_admin) {
            $allBusinesses = Business::with('branches:id,business_id,name,code,is_active,subscription_status,trial_ends_at')
                ->get()
                ->map(fn ($b) => [
                    'business_id' => $b->id,
                    'business_name' => $b->name,
                    'slug' => $b->slug,
                    'logo_url' => $b->logo_url,
                    'role' => 'platform_super_admin',
                    'role_name' => 'Platform Super Admin',
                    'permissions' => ['*'],
                    'assigned_branch_id' => null,
                    'branches' => $b->branches->map(fn ($br) => [
                        'id' => $br->id,
                        'business_id' => $br->business_id,
                        'name' => $br->name,
                        'code' => $br->code,
                        'is_active' => (bool) $br->is_active,
                        'subscription_status' => $br->subscription_status ?? 'trial',
                        'trial_ends_at' => $br->trial_ends_at?->toISOString(),
                        'trial_days_remaining' => $br->getTrialDaysRemaining(),
                        'is_accessible' => $br->isAccessible(),
                    ])->values(),
                    'is_active' => (bool) $b->is_active,
                    'subscription_status' => $b->subscription_status,
                    'trial_ends_at' => $b->trial_ends_at?->toISOString(),
                    'trial_days_remaining' => $b->getTrialDaysRemaining(),
                    'is_accessible' => $b->isAccessible(),
                ]);
            $staffBusinesses = $allBusinesses;
        }

        $customerBusinesses = $user->customer?->businessCustomers
            ->map(fn ($bc) => [
                'business_id' => $bc->business_id,
                'business_name' => $bc->business?->name,
                'slug' => $bc->business?->slug,
                'member_code' => $bc->member_code,
                'status' => $bc->status,
                'joined_at' => $bc->joined_at,
                'subscription_status' => $bc->business?->subscription_status ?? 'trial',
                'trial_ends_at' => $bc->business?->trial_ends_at?->toISOString(),
                'trial_days_remaining' => $bc->business?->getTrialDaysRemaining() ?? 0,
                'is_accessible' => $bc->business?->isAccessible() ?? false,
            ])
            ->values() ?? [];

        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'phone' => $user->phone,
            'is_super_admin' => $user->is_super_admin,
            'customer' => $user->customer ? [
                'id' => $user->customer->id,
                'full_name' => $user->customer->full_name,
                'phone' => $user->customer->phone,
                'qr_token' => $user->customer->activeQrCode?->token,
            ] : null,
            'staff_businesses' => $staffBusinesses,
            'customer_businesses' => $customerBusinesses,
        ];
    }
}
