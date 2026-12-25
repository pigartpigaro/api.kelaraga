<?php

namespace App\Modules\CheckIns\Models;

use App\Models\User;
use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Businesses\Models\Business;
use App\Modules\CheckIns\Models\BranchQrCode;
use App\Modules\CheckIns\Models\CustomerQrCode;
use App\Modules\Customers\Models\Customer;
use App\Modules\Memberships\Models\Membership;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CheckIn extends Model
{
    protected $fillable = [
        'business_id',
        'branch_id',
        'customer_id',
        'membership_id',
        'qr_code_id',
        'qr_code_type',
        'check_in_method',
        'checked_in_at',
        'checked_out_at',
        'status',
        'verified_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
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

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Polymorphic relationship to the QR code used for this check-in.
     * Can be either BranchQrCode or CustomerQrCode.
     */
    public function qrCode(): MorphTo
    {
        return $this->morphTo('qr_code', 'qr_code_type', 'qr_code_id');
    }

    /**
     * Get the branch QR code if this check-in used a branch QR.
     */
    public function branchQrCode(): BelongsTo
    {
        return $this->belongsTo(BranchQrCode::class, 'qr_code_id')
            ->where('qr_code_type', 'branch_qr');
    }

    /**
     * Get the customer QR code if this check-in used a customer QR.
     */
    public function customerQrCode(): BelongsTo
    {
        return $this->belongsTo(CustomerQrCode::class, 'qr_code_id')
            ->where('qr_code_type', 'customer_qr');
    }
}
