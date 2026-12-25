<?php

namespace App\Modules\Businesses\Models;

use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Sports\Models\Sport;
use App\Modules\Staff\Models\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Business extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'logo_url',
        'email',
        'phone',
        'address',
        'timezone',
        'currency',
        'checkin_settings',
        'operational_settings',
        'is_active',
        'trial_ends_at',
        'subscription_status',
    ];

    protected function casts(): array
    {
        return [
            'checkin_settings' => 'array',
            'operational_settings' => 'array',
            'is_active' => 'boolean',
            'trial_ends_at' => 'datetime',
        ];
    }

    public function branches(): HasMany
    {
        return $this->hasMany(BusinessBranch::class);
    }

    public function sports(): HasMany
    {
        return $this->hasMany(Sport::class);
    }

    public function businessUsers(): HasMany
    {
        return $this->hasMany(BusinessUser::class);
    }

    public function staffProfiles(): HasMany
    {
        return $this->hasMany(Staff::class);
    }

    public function getCheckinCooldownMinutes(): int
    {
        $settings = $this->checkin_settings ?? [];
        return (int) ($settings['cooldown_minutes'] ?? 60);
    }

    public function isTrialActive(): bool
    {
        if ($this->subscription_status !== 'trial') {
            return false;
        }

        return $this->trial_ends_at && $this->trial_ends_at->isFuture();
    }

    public function isAccessible(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return $this->isTrialActive() || $this->subscription_status === 'active';
    }

    public function getTrialDaysRemaining(): int
    {
        if ($this->subscription_status !== 'trial' || ! $this->trial_ends_at || $this->trial_ends_at->isPast()) {
            return 0;
        }

        return max(0, (int) ceil(now()->diffInSeconds($this->trial_ends_at, false) / 86400));
    }
}
