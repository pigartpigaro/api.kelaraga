<?php

namespace App\Modules\Branches\Models;

use App\Modules\Businesses\Models\Business;
use App\Modules\CheckIns\Models\BranchQrCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class BusinessBranch extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'business_id',
        'name',
        'code',
        'phone',
        'address',
        'city',
        'operational_hours',
        'is_active',
        'trial_ends_at',
        'subscription_status',
    ];

    protected function casts(): array
    {
        return [
            'operational_hours' => 'array',
            'is_active' => 'boolean',
            'trial_ends_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function qrCodes(): HasMany
    {
        return $this->hasMany(BranchQrCode::class, 'branch_id');
    }

    public function activeQrCode(): HasOne
    {
        return $this->hasOne(BranchQrCode::class, 'branch_id')->where('is_active', true)->latestOfMany();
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
