<?php

namespace App\Modules\CheckIns\Models;

use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Businesses\Models\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class BranchQrCode extends Model
{
    protected $fillable = [
        'business_id',
        'branch_id',
        'token',
        'label',
        'is_active',
        'rotated_at',
        'expires_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'rotated_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(BusinessBranch::class, 'branch_id');
    }

    /**
     * Check-ins that used this branch QR code.
     */
    public function checkIns(): MorphMany
    {
        return $this->morphMany(CheckIn::class, 'qr_code', 'qr_code_type', 'qr_code_id');
    }
}
