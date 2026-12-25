<?php

namespace App\Shared\Services;

use App\Models\User;
use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Businesses\Models\Business;
use App\Modules\Staff\Models\Role;
use App\Modules\Staff\Models\Staff;

class BusinessContext
{
    public ?Business $business = null;
    public ?BusinessBranch $branch = null;
    public ?User $user = null;
    public ?Role $role = null;
    public ?Staff $staff = null;

    /** @var array<string> */
    public array $permissions = [];

    public function set(
        Business $business,
        User $user,
        ?BusinessBranch $branch = null,
        ?Role $role = null,
        ?Staff $staff = null,
        array $permissions = []
    ): void {
        $this->business = $business;
        $this->user = $user;
        $this->branch = $branch;
        $this->role = $role;
        $this->staff = $staff;
        $this->permissions = $permissions;
    }

    public function businessId(): int
    {
        if (! $this->business) {
            abort(400, 'Business context is not resolved.');
        }

        return $this->business->id;
    }

    public function branchId(): ?int
    {
        if ($this->staff && $this->staff->branch_id) {
            return $this->staff->branch_id;
        }

        return $this->branch?->id;
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->user?->is_super_admin) {
            return true;
        }

        if ($this->role?->slug === 'business_owner') {
            return true;
        }

        return in_array($permission, $this->permissions, true);
    }
}
