<?php

namespace App\Modules\Customers\Models;

use App\Modules\Businesses\Models\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BusinessCustomer extends Model
{
    protected $fillable = [
        'business_id',
        'customer_id',
        'member_code',
        'status',
        'notes',
        'joined_at',
    ];

    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Generate a consistent member code for a business-customer pair.
     * Format: {BUSINESS_PREFIX}-{CUSTOMER_ID_PADDED}
     * e.g., ASS-0042, PSH-0123
     */
    public static function generateMemberCode(Business $business, int $customerId): string
    {
        $prefix = Str::upper(Str::substr($business->slug, 0, 3));
        // Fallback if slug is too short
        $prefix = $prefix ?: 'BCS';
        return "{$prefix}-" . Str::padLeft((string) $customerId, 5, '0');
    }
}
