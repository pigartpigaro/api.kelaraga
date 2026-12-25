<?php

namespace App\Modules\CheckIns\Models;

use App\Modules\Customers\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class CustomerQrCode extends Model
{
    protected $fillable = [
        'customer_id',
        'token',
        'is_active',
        'issued_at',
        'expires_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'issued_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Check-ins that used this customer QR code.
     */
    public function checkIns(): MorphMany
    {
        return $this->morphMany(CheckIn::class, 'qr_code', 'qr_code_type', 'qr_code_id');
    }
}
