<?php

namespace App\Modules\Customers\Models;

use App\Models\User;
use App\Modules\CheckIns\Models\CustomerQrCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Customer extends Model
{
    protected $fillable = [
        'user_id',
        'full_name',
        'phone',
        'gender',
        'birth_date',
        'address',
        'emergency_contact',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function businessCustomers(): HasMany
    {
        return $this->hasMany(BusinessCustomer::class);
    }

    public function qrCodes(): HasMany
    {
        return $this->hasMany(CustomerQrCode::class);
    }

    public function activeQrCode(): HasOne
    {
        return $this->hasOne(CustomerQrCode::class)
            ->where('is_active', true)
            ->latest('issued_at');
    }
}
