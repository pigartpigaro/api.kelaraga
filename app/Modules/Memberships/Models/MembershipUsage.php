<?php

namespace App\Modules\Memberships\Models;

use App\Modules\Services\Models\Service;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MembershipUsage extends Model
{
    protected $fillable = [
        'business_id',
        'membership_id',
        'service_id',
        'service_usage_id',
        'sessions_used',
        'used_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'used_at' => 'datetime',
        ];
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
