<?php

namespace App\Modules\Staff\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Businesses\Models\BusinessUser;
use App\Modules\Staff\Models\Permission;
use App\Modules\Staff\Models\Role;
use App\Modules\Staff\Models\Staff;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StaffController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function index(): JsonResponse
    {
        $businessId = $this->context->businessId();
        $branchId = $this->context->branchId();

        $staff = Staff::with(['user:id,name,username,email,phone,is_active', 'branch:id,name,code'])
            ->where('business_id', $businessId)
            ->when($branchId, fn ($q) => $q->where(fn ($sub) => $sub->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->get()
            ->map(function ($s) use ($businessId) {
                $bu = BusinessUser::with('role:id,name,slug')
                    ->where('business_id', $businessId)
                    ->where('user_id', $s->user_id)
                    ->first();

                return [
                    'id' => $s->id,
                    'user_id' => $s->user_id,
                    'name' => $s->user?->name,
                    'username' => $s->user?->username,
                    'email' => $s->user?->email,
                    'phone' => $s->user?->phone,
                    'branch_id' => $s->branch_id,
                    'branch' => $s->branch,
                    'employee_code' => $s->employee_code,
                    'position' => $s->position,
                    'role_id' => $bu?->role_id,
                    'role' => $bu?->role,
                    'is_active' => $s->is_active,
                ];
            });

        return $this->success($staff);
    }

    public function roles(): JsonResponse
    {
        $this->ensureGranularPermissions();
        $businessId = $this->context->businessId();
        $allRoles = Role::with('permissions:id,name,slug,group')
            ->where(fn ($q) => $q->whereNull('business_id')->orWhere('business_id', $businessId))
            ->orderBy('id')
            ->get();

        $customSlugs = $allRoles->where('business_id', $businessId)->pluck('slug')->all();
        $roles = $allRoles->filter(function ($r) use ($businessId, $customSlugs) {
            if ($r->business_id === null && in_array($r->slug, $customSlugs, true)) {
                return false;
            }
            return true;
        })->values();

        $permissions = Permission::orderBy('group')->orderBy('id')->get();

        return $this->success([
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }

    public function storeRole(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'permission_ids' => ['required', 'array', 'min:1'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $businessId = $this->context->businessId();

        $role = DB::transaction(function () use ($validated, $businessId) {
            $role = Role::create([
                'business_id' => $businessId,
                'name' => $validated['name'],
                'slug' => Str::slug($validated['name'], '_') . '_' . Str::lower(Str::random(4)),
                'description' => $validated['description'] ?? null,
                'is_system' => false,
            ]);
            $role->permissions()->sync($validated['permission_ids']);

            return $role->load('permissions:id,name,slug,group');
        });

        return $this->created($role, 'Role hak akses berhasil dibuat.');
    }

    public function updateRole(Request $request, int $id): JsonResponse
    {
        $businessId = $this->context->businessId();
        $role = Role::where(fn ($q) => $q->where('business_id', $businessId)->orWhereNull('business_id'))
            ->findOrFail($id);

        if (in_array($role->slug, ['business_owner', 'super_admin'], true)) {
            return $this->error('Role bawaan pemilik/super admin tidak dapat diubah.', 403);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'permission_ids' => ['sometimes', 'array', 'min:1'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $updatedRole = DB::transaction(function () use ($role, $validated, $businessId) {
            if ($role->business_id === $businessId) {
                $role->update(collect($validated)->only(['name', 'description'])->all());
                if (isset($validated['permission_ids'])) {
                    $role->permissions()->sync($validated['permission_ids']);
                }
                return $role;
            }

            $customRole = Role::firstOrCreate(
                ['business_id' => $businessId, 'slug' => $role->slug],
                [
                    'name' => $validated['name'] ?? $role->name,
                    'description' => $validated['description'] ?? $role->description,
                    'is_system' => false,
                ]
            );
            $customRole->update([
                'name' => $validated['name'] ?? $customRole->name,
                'description' => $validated['description'] ?? $customRole->description,
            ]);
            if (isset($validated['permission_ids'])) {
                $customRole->permissions()->sync($validated['permission_ids']);
            }

            BusinessUser::where('business_id', $businessId)
                ->where('role_id', $role->id)
                ->update(['role_id' => $customRole->id]);

            return $customRole;
        });

        return $this->success($updatedRole->fresh('permissions:id,name,slug,group'), 'Hak akses role berhasil diperbarui.');
    }

    private function ensureGranularPermissions(): void
    {
        $newPerms = [
            ['slug' => 'expenses.view', 'name' => 'Lihat Pengeluaran Usaha', 'group' => 'expenses'],
            ['slug' => 'expenses.manage', 'name' => 'Catat & Hapus Pengeluaran', 'group' => 'expenses'],
            ['slug' => 'products.manage', 'name' => 'Kelola Produk & F&B', 'group' => 'products'],
        ];

        $adminRoleIds = Role::whereIn('slug', ['business_owner', 'business_admin', 'branch_manager'])->pluck('id')->all();

        foreach ($newPerms as $item) {
            $perm = Permission::firstOrCreate(['slug' => $item['slug']], $item);
            if ($perm->wasRecentlyCreated && ! empty($adminRoleIds)) {
                $perm->roles()->syncWithoutDetaching($adminRoleIds);
            }
        }
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'min:3', 'max:80', 'alpha_dash'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:6'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'branch_id' => ['nullable', 'integer'],
            'employee_code' => ['nullable', 'string', 'max:50'],
            'position' => ['nullable', 'string', 'max:100'],
        ]);

        $businessId = $this->context->businessId();

        $staff = DB::transaction(function () use ($validated, $businessId) {
            $user = ! empty($validated['username'])
                ? User::where('username', $validated['username'])->first()
                : (! empty($validated['email']) ? User::where('email', $validated['email'])->first() : null);

            if (! $user) {
                if (! empty($validated['email']) && User::where('email', $validated['email'])->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'email' => ['Email tersebut sudah digunakan oleh akun lain.'],
                    ]);
                }

                $baseUsername = $validated['username'] ?? (Str::slug($validated['name'], '_') . '_' . Str::lower(Str::random(4)));
                $user = User::create([
                    'name' => $validated['name'],
                    'username' => $baseUsername,
                    'email' => $validated['email'] ?? null,
                    'phone' => $validated['phone'] ?? null,
                    'password' => Hash::make($validated['password'] ?? 'password'),
                    'is_active' => true,
                ]);
            }

            BusinessUser::updateOrCreate(
                ['business_id' => $businessId, 'user_id' => $user->id],
                ['role_id' => $validated['role_id'], 'is_active' => true, 'joined_at' => now()]
            );

            return Staff::updateOrCreate(
                ['business_id' => $businessId, 'user_id' => $user->id],
                [
                    'branch_id' => $validated['branch_id'] ?? null,
                    'employee_code' => $validated['employee_code'] ?? null,
                    'position' => $validated['position'] ?? null,
                    'is_active' => true,
                ]
            );
        });

        return $this->created($staff->load(['user:id,name,username,email', 'branch:id,name']), 'Staf berhasil ditambahkan.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $businessId = $this->context->businessId();
        $staff = Staff::where('business_id', $businessId)->findOrFail($id);

        $validated = $request->validate([
            'role_id' => ['sometimes', 'integer', 'exists:roles,id'],
            'branch_id' => ['nullable', 'integer'],
            'position' => ['nullable', 'string', 'max:100'],
            'is_active' => ['boolean'],
        ]);

        DB::transaction(function () use ($staff, $businessId, $validated) {
            $staff->update(collect($validated)->only(['branch_id', 'position', 'is_active'])->all());

            $buData = [];
            if (isset($validated['role_id'])) {
                $buData['role_id'] = $validated['role_id'];
            }
            if (array_key_exists('is_active', $validated)) {
                $buData['is_active'] = $validated['is_active'];
            }
            if ($buData !== []) {
                BusinessUser::where('business_id', $businessId)
                    ->where('user_id', $staff->user_id)
                    ->update($buData);
            }
        });

        return $this->success($staff->fresh(['user:id,name,username,email', 'branch:id,name']), 'Data staf berhasil diperbarui.');
    }

    // ============ Super Admin Methods ============

    public function indexForSuperAdmin(Request $request, int $businessId): JsonResponse
    {
        $query = Staff::with(['user:id,name,username,email,phone,is_active', 'branch:id,name,code'])
            ->where('business_id', $businessId);

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if ($request->filled('search')) {
            $query->whereHas('user', fn ($q) => $q->where('name', 'like', "%{$request->search}%")
                ->orWhere('username', 'like', "%{$request->search}%")
                ->orWhere('email', 'like', "%{$request->search}%"));
        }

        $staff = $query->orderBy('employee_code')->paginate($request->integer('per_page', 15));

        $staff->getCollection()->transform(function ($s) use ($businessId) {
            $bu = BusinessUser::with('role:id,name,slug')
                ->where('business_id', $businessId)
                ->where('user_id', $s->user_id)
                ->first();

            return [
                'id' => $s->id,
                'user_id' => $s->user_id,
                'name' => $s->user?->name,
                'username' => $s->user?->username,
                'email' => $s->user?->email,
                'phone' => $s->user?->phone,
                'branch_id' => $s->branch_id,
                'branch' => $s->branch,
                'employee_code' => $s->employee_code,
                'position' => $s->position,
                'role_id' => $bu?->role_id,
                'role' => $bu?->role,
                'is_active' => $s->is_active,
                'bu_is_active' => $bu?->is_active,
            ];
        });

        return $this->success($staff);
    }

    public function storeForSuperAdmin(Request $request, int $businessId): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'min:3', 'max:80', 'alpha_dash'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:6'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'branch_id' => ['nullable', 'integer', 'exists:business_branches,id'],
            'employee_code' => ['nullable', 'string', 'max:50'],
            'position' => ['nullable', 'string', 'max:100'],
        ]);

        $staff = DB::transaction(function () use ($validated, $businessId) {
            $user = ! empty($validated['username'])
                ? User::where('username', $validated['username'])->first()
                : (! empty($validated['email']) ? User::where('email', $validated['email'])->first() : null);

            if (! $user) {
                if (! empty($validated['email']) && User::where('email', $validated['email'])->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'email' => ['Email tersebut sudah digunakan oleh akun lain.'],
                    ]);
                }

                $baseUsername = $validated['username'] ?? (Str::slug($validated['name'], '_') . '_' . Str::lower(Str::random(4)));
                $user = User::create([
                    'name' => $validated['name'],
                    'username' => $baseUsername,
                    'email' => $validated['email'] ?? null,
                    'phone' => $validated['phone'] ?? null,
                    'password' => Hash::make($validated['password'] ?? 'password'),
                    'is_active' => true,
                ]);
            }

            BusinessUser::updateOrCreate(
                ['business_id' => $businessId, 'user_id' => $user->id],
                ['role_id' => $validated['role_id'], 'is_active' => true, 'joined_at' => now()]
            );

            return Staff::updateOrCreate(
                ['business_id' => $businessId, 'user_id' => $user->id],
                [
                    'branch_id' => $validated['branch_id'] ?? null,
                    'employee_code' => $validated['employee_code'] ?? null,
                    'position' => $validated['position'] ?? null,
                    'is_active' => true,
                ]
            );
        });

        return $this->created($staff->load(['user:id,name,username,email', 'branch:id,name']), 'Staf berhasil ditambahkan.');
    }

    public function updateForSuperAdmin(Request $request, int $businessId, int $staffId): JsonResponse
    {
        $staff = Staff::where('business_id', $businessId)->findOrFail($staffId);

        $validated = $request->validate([
            'role_id' => ['sometimes', 'integer', 'exists:roles,id'],
            'branch_id' => ['nullable', 'integer', 'exists:business_branches,id'],
            'position' => ['nullable', 'string', 'max:100'],
            'is_active' => ['boolean'],
        ]);

        DB::transaction(function () use ($staff, $businessId, $validated) {
            $staff->update(collect($validated)->only(['branch_id', 'position', 'is_active'])->all());

            $buData = [];
            if (isset($validated['role_id'])) {
                $buData['role_id'] = $validated['role_id'];
            }
            if (array_key_exists('is_active', $validated)) {
                $buData['is_active'] = $validated['is_active'];
            }
            if ($buData !== []) {
                BusinessUser::where('business_id', $businessId)
                    ->where('user_id', $staff->user_id)
                    ->update($buData);
            }
        });

        return $this->success($staff->fresh(['user:id,name,username,email', 'branch:id,name']), 'Data staf berhasil diperbarui.');
    }

    public function destroyForSuperAdmin(int $businessId, int $staffId): JsonResponse
    {
        $staff = Staff::where('business_id', $businessId)->findOrFail($staffId);
        $userId = $staff->user_id;
        $staff->delete();

        // Also remove BusinessUser link
        BusinessUser::where('business_id', $businessId)->where('user_id', $userId)->delete();

        return $this->success(null, 'Staf berhasil dihapus dari business ini.');
    }
}
