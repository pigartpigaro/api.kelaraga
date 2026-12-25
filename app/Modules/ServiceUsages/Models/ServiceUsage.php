<?php

namespace App\Modules\ServiceUsages\Models;

use App\Models\User;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Businesses\Models\Business;
use App\Modules\CheckIns\Models\CheckIn;
use App\Modules\Customers\Models\Customer;
use App\Modules\Memberships\Models\Membership;
use App\Modules\Resources\Models\Resource;
use App\Modules\Services\Models\Service;
use App\Modules\Sports\Models\Sport;
use App\Modules\Transactions\Models\Transaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceUsage extends Model
{
    protected $fillable = [
        'business_id',
        'branch_id',
        'customer_id',
        'service_id',
        'sport_id',
        'sport_name',
        'resource_id',
        'booking_id',
        'transaction_id',
        'membership_id',
        'check_in_id',
        'used_at',
        'quantity',
        'status',
        'recorded_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'used_at' => 'datetime',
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

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }

    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function checkIn(): BelongsTo
    {
        return $this->belongsTo(CheckIn::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
