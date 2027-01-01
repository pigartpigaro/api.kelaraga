<?php

namespace App\Modules\CheckIns\Services;

use App\Models\User;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Businesses\Models\Business;
use App\Modules\CheckIns\Models\BranchQrCode;
use App\Modules\CheckIns\Models\CheckIn;
use App\Modules\CheckIns\Models\CustomerQrCode;
use App\Modules\Customers\Models\BusinessCustomer;
use App\Modules\Customers\Models\Customer;
use App\Modules\Memberships\Models\Membership;
use App\Modules\Memberships\Models\MembershipUsage;
use App\Modules\Services\Models\Service;
use App\Modules\ServiceUsages\Models\ServiceUsage;
use App\Modules\Transactions\Models\Transaction;
use App\Shared\Services\ActivityLogger;
use App\Shared\Services\BusinessContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckInService
{
    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function scanBranchQrByCustomer(
        User $user,
        string $token,
        ?string $notes = null,
        ?int $membershipId = null,
        bool $skipMembership = false
    ): array|CheckIn {
        $qr = BranchQrCode::with(['business', 'branch'])
            ->where('token', $token)
            ->where('is_active', true)
            ->first();

        if (! $qr || ($qr->expires_at && $qr->expires_at->isPast())) {
            throw ValidationException::withMessages(['qr_token' => ['QR Code cabang tidak valid atau sudah kedaluwarsa.']]);
        }

        if (! $qr->business?->is_active || ! $qr->branch?->is_active) {
            throw ValidationException::withMessages(['qr_token' => ['Business atau cabang sedang tidak aktif.']]);
        }

        // Cek trial/accessibility business
        if (! $qr->business->isAccessible()) {
            $message = $qr->business->subscription_status === 'expired'
                ? 'Masa trial tempat usaha ini telah berakhir. Silakan hubungi manajemen untuk info langganan.'
                : 'Tempat usaha ini sedang tidak tersedia.';

            throw ValidationException::withMessages([
                'qr_token' => [$message],
                'subscription_status' => $qr->business->subscription_status,
                'trial_ends_at' => $qr->business->trial_ends_at?->toISOString(),
                'trial_days_remaining' => $qr->business->getTrialDaysRemaining(),
            ]);
        }

        $checkinSettings = $qr->business->checkin_settings ?? [];
        if (! ($checkinSettings['allow_customer_scan'] ?? true)) {
            throw ValidationException::withMessages(['qr_token' => ['Check-in mandiri melalui scan QR cabang dinonaktifkan oleh business ini.']]);
        }

        $customer = $user->customer;
        if (! $customer) {
            throw ValidationException::withMessages([
                'customer' => ['Profil pelanggan belum lengkap. Silakan lengkapi data profil di pengaturan akun sebelum check-in.']
            ]);
        }

        return $this->recordCheckIn(
            business: $qr->business,
            branch: $qr->branch,
            customer: $customer,
            qrCodeId: $qr->id,
            qrCodeType: 'branch_qr',
            method: 'customer_scan',
            verifiedBy: null,
            notes: $notes,
            membershipId: $membershipId,
            skipMembership: $skipMembership
        );
    }

    public function scanCustomerQrByStaff(
        string $token,
        ?int $requestedBranchId,
        int $staffUserId,
        ?string $notes = null,
        ?int $membershipId = null,
        bool $skipMembership = false
    ): array|CheckIn {
        $business = $this->context->business;
        $branchId = $this->context->branchId() ?? $requestedBranchId;

        if (! $branchId) {
            throw ValidationException::withMessages(['branch_id' => ['Pilih cabang terlebih dahulu untuk melakukan check-in.']]);
        }

        $branch = BusinessBranch::where('id', $branchId)
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->first();

        if (! $branch) {
            throw ValidationException::withMessages(['branch_id' => ['Cabang tidak ditemukan atau tidak aktif.']]);
        }

        $checkinSettings = $business->checkin_settings ?? [];
        if (! ($checkinSettings['allow_staff_scan'] ?? true)) {
            throw ValidationException::withMessages(['qr_token' => ['Scan QR pelanggan oleh petugas dinonaktifkan.']]);
        }

        $qr = CustomerQrCode::with('customer')
            ->where('token', $token)
            ->where('is_active', true)
            ->first();

        if (! $qr || ($qr->expires_at && $qr->expires_at->isPast()) || ! $qr->customer) {
            throw ValidationException::withMessages(['qr_token' => ['QR Code pelanggan tidak valid atau sudah dinonaktifkan.']]);
        }

        return $this->recordCheckIn(
            business: $business,
            branch: $branch,
            customer: $qr->customer,
            qrCodeId: $qr->id,
            qrCodeType: 'customer_qr',
            method: 'staff_scan',
            verifiedBy: $staffUserId,
            notes: $notes,
            membershipId: $membershipId,
            skipMembership: $skipMembership
        );
    }

    public function recordCheckIn(
        Business $business,
        BusinessBranch $branch,
        Customer $customer,
        ?int $qrCodeId,
        string $qrCodeType,
        string $method,
        ?int $verifiedBy,
        ?string $notes = null,
        ?int $membershipId = null,
        bool $skipMembership = false
    ): array|CheckIn {
        return DB::transaction(function () use ($business, $branch, $customer, $qrCodeId, $qrCodeType, $method, $verifiedBy, $notes, $membershipId, $skipMembership) {
            $bizCustomer = BusinessCustomer::firstOrCreate(
                ['business_id' => $business->id, 'customer_id' => $customer->id],
                [
                    'member_code' => BusinessCustomer::generateMemberCode($business, $customer->id),
                    'status' => 'active',
                    'joined_at' => now(),
                ]
            );

            if ($bizCustomer->status !== 'active') {
                throw ValidationException::withMessages([
                    'customer' => ['Status keanggotaan pelanggan pada business ini sedang ' . $bizCustomer->status . '.'],
                ]);
            }

            $this->expireStaleCheckIns($business->id, $customer->id);

            $activeExists = CheckIn::where('business_id', $business->id)
                ->where('branch_id', $branch->id)
                ->where('customer_id', $customer->id)
                ->where('status', 'active')
                ->exists();

            if ($activeExists) {
                throw ValidationException::withMessages([
                    'check_in' => ['Pelanggan masih memiliki sesi check-in aktif di cabang ini. Lakukan check-out terlebih dahulu.'],
                ]);
            }

            $cooldownMinutes = $business->getCheckinCooldownMinutes();
            if ($cooldownMinutes > 0) {
                $recentExists = CheckIn::where('business_id', $business->id)
                    ->where('branch_id', $branch->id)
                    ->where('customer_id', $customer->id)
                    ->whereNotIn('status', ['cancelled', 'checked_out'])
                    ->where('checked_in_at', '>=', now()->subMinutes($cooldownMinutes))
                    ->exists();

                if ($recentExists) {
                    throw ValidationException::withMessages([
                        'check_in' => ["Check-in duplikat dicegah. Tunggu minimal {$cooldownMinutes} menit sebelum check-in ulang."],
                    ]);
                }
            }

            // Tandai membership yang sudah lewat masa aktif sebagai expired
            Membership::where('business_id', $business->id)
                ->where('customer_id', $customer->id)
                ->where('status', 'active')
                ->whereNotNull('ends_at')
                ->where('ends_at', '<', now())
                ->update(['status' => 'expired']);

            $activeMemberships = Membership::with(['package:id,name,package_type,branch_id', 'package.items:id,package_id,service_id'])
                ->where('business_id', $business->id)
                ->where('customer_id', $customer->id)
                ->where('status', 'active')
                ->where(fn ($q) => $q->whereNull('remaining_sessions')->orWhere('remaining_sessions', '>', 0))
                ->whereHas('package', fn ($pq) => $pq->whereNull('branch_id')->orWhere('branch_id', $branch->id))
                ->orderByDesc('starts_at')
                ->get();

            $isCustomerSelfScan = $method === 'customer_scan';
            $effectiveSkipMembership = $isCustomerSelfScan ? false : $skipMembership;

            if (! $isCustomerSelfScan && ! $effectiveSkipMembership && ! $membershipId) {
                $unpaidBooking = Booking::with(['items.service:id,name', 'items.resource:id,name'])
                    ->where('business_id', $business->id)
                    ->where('branch_id', $branch->id)
                    ->where('customer_id', $customer->id)
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->whereDate('scheduled_date', today())
                    ->whereDoesntHave('transactions', fn ($q) => $q->where('status', 'paid'))
                    ->orderBy('start_time')
                    ->first();

                if ($unpaidBooking) {
                    return [
                        'requires_booking_payment' => true,
                        'customer' => $customer->only(['id', 'full_name', 'phone']),
                        'branch' => $branch->only(['id', 'name', 'code']),
                        'booking' => [
                            'id' => $unpaidBooking->id,
                            'booking_code' => $unpaidBooking->booking_code,
                            'status' => $unpaidBooking->status,
                            'total_amount' => (float) $unpaidBooking->total_amount,
                            'start_time' => $unpaidBooking->start_time?->toISOString(),
                            'end_time' => $unpaidBooking->end_time?->toISOString(),
                            'items' => $unpaidBooking->items->map(fn ($item) => [
                                'service_id' => $item->service_id,
                                'service_name' => $item->service?->name,
                                'resource_name' => $item->resource?->name,
                                'quantity' => (int) $item->quantity,
                                'unit_price' => (float) $item->unit_price,
                                'subtotal' => (float) $item->subtotal,
                            ])->values()->all(),
                        ],
                        'memberships' => $activeMemberships->map(fn ($m) => [
                            'id' => $m->id,
                            'package_id' => $m->package_id,
                            'package_name' => $m->package?->name,
                            'package_type' => $m->package?->package_type,
                            'remaining_sessions' => $m->remaining_sessions,
                            'ends_at' => $m->ends_at?->toISOString(),
                        ])->values()->all(),
                    ];
                }
            }

            $selectedMembership = null;
            if (! $effectiveSkipMembership) {
                if ($membershipId) {
                    $selectedMembership = $activeMemberships->firstWhere('id', $membershipId);
                    if (! $selectedMembership) {
                        throw ValidationException::withMessages([
                            'membership_id' => ['Paket membership yang dipilih tidak aktif atau tidak berlaku di cabang ini.'],
                        ]);
                    }
                } elseif ($activeMemberships->count() >= 1) {
                    return [
                        'requires_membership_selection' => true,
                        'customer' => $customer->only(['id', 'full_name', 'phone']),
                        'business' => $business->only(['id', 'name']),
                        'branch' => $branch->only(['id', 'name', 'code']),
                        'memberships' => $activeMemberships->map(fn ($m) => [
                            'id' => $m->id,
                            'package_id' => $m->package_id,
                            'package_name' => $m->package?->name,
                            'package_type' => $m->package?->package_type,
                            'remaining_sessions' => $m->remaining_sessions,
                            'ends_at' => $m->ends_at?->toISOString(),
                        ])->values()->all(),
                    ];
                } elseif ($isCustomerSelfScan) {
                    throw ValidationException::withMessages([
                        'membership_id' => ['Anda tidak memiliki paket membership aktif di cabang ini. Untuk check-in reservasi, silakan tunjukkan QR Anda ke kasir/pengelola.'],
                    ]);
                }
            }

            if ($selectedMembership) {
                $lockedMembership = Membership::lockForUpdate()->findOrFail($selectedMembership->id);
                if ($lockedMembership->remaining_sessions !== null) {
                    if ($lockedMembership->remaining_sessions < 1) {
                        throw ValidationException::withMessages([
                            'membership_id' => ['Sisa sesi membership sudah habis.'],
                        ]);
                    }
                    $newRemaining = $lockedMembership->remaining_sessions - 1;
                    $lockedMembership->update([
                        'remaining_sessions' => $newRemaining,
                        'status' => $newRemaining === 0 ? 'exhausted' : 'active',
                    ]);
                }

                $firstServiceId = $selectedMembership->package?->items->first()?->service_id;
                if ($firstServiceId) {
                    MembershipUsage::create([
                        'business_id' => $business->id,
                        'membership_id' => $lockedMembership->id,
                        'service_id' => $firstServiceId,
                        'sessions_used' => 1,
                        'used_at' => now(),
                        'notes' => $notes ? "Check-in: {$notes}" : 'Otomatis saat check-in',
                    ]);
                }
            }

            $checkIn = CheckIn::create([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'membership_id' => $selectedMembership?->id,
                'qr_code_id' => $qrCodeId,
                'qr_code_type' => $qrCodeType,
                'check_in_method' => $method,
                'checked_in_at' => now(),
                'status' => 'active',
                'verified_by' => $verifiedBy,
                'notes' => $notes,
            ]);

            ActivityLogger::log(
                action: 'check_in.created',
                businessId: $business->id,
                branchId: $branch->id,
                userId: $verifiedBy ?? $customer->user_id,
                subjectType: CheckIn::class,
                subjectId: $checkIn->id,
                properties: [
                    'customer_id' => $customer->id,
                    'membership_id' => $selectedMembership?->id,
                    'method' => $method,
                    'qr_code_type' => $qrCodeType,
                ]
            );

            return $checkIn->load(['customer', 'branch', 'business', 'verifier', 'membership.package']);
        });
    }

    public function checkOut(CheckIn $checkIn, int $actorUserId): CheckIn
    {
        if ($checkIn->status !== 'active') {
            throw ValidationException::withMessages(['status' => ['Check-in sudah tidak aktif.']]);
        }

        $checkIn->update([
            'status' => 'checked_out',
            'checked_out_at' => now(),
        ]);

        ActivityLogger::log(
            action: 'check_in.checked_out',
            businessId: $checkIn->business_id,
            branchId: $checkIn->branch_id,
            userId: $actorUserId,
            subjectType: CheckIn::class,
            subjectId: $checkIn->id
        );

        return $checkIn->fresh(['customer', 'branch', 'verifier']);
    }

    public function regenerateCustomerQr(Customer $customer): CustomerQrCode
    {
        return DB::transaction(function () use ($customer) {
            CustomerQrCode::where('customer_id', $customer->id)
                ->where('is_active', true)
                ->update([
                    'is_active' => false,
                    'revoked_at' => now(),
                ]);

            return CustomerQrCode::create([
                'customer_id' => $customer->id,
                'token' => bin2hex(random_bytes(24)),
                'is_active' => true,
                'issued_at' => now(),
            ]);
        });
    }

    public function rotateBranchQr(BusinessBranch $branch, string $label = 'Main Entrance QR'): BranchQrCode
    {
        return DB::transaction(function () use ($branch, $label) {
            BranchQrCode::where('business_id', $branch->business_id)
                ->where('branch_id', $branch->id)
                ->where('is_active', true)
                ->update([
                    'is_active' => false,
                    'revoked_at' => now(),
                ]);

            $qr = BranchQrCode::create([
                'business_id' => $branch->business_id,
                'branch_id' => $branch->id,
                'token' => bin2hex(random_bytes(24)),
                'label' => $label,
                'is_active' => true,
                'rotated_at' => now(),
            ]);

            ActivityLogger::log(
                action: 'branch_qr.rotated',
                businessId: $branch->business_id,
                branchId: $branch->id,
                subjectType: BranchQrCode::class,
                subjectId: $qr->id
            );

            return $qr;
        });
    }

    public function expireStaleCheckIns(?int $businessId = null, ?int $customerId = null): void
    {
        $activeCheckIns = CheckIn::where('status', 'active')
            ->when($businessId, fn ($q) => $q->where('business_id', $businessId))
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->get();

        foreach ($activeCheckIns as $checkIn) {
            $expiresAt = $this->resolveExpiryTime($checkIn);
            if (now()->greaterThanOrEqualTo($expiresAt)) {
                $checkIn->update([
                    'status' => 'checked_out',
                    'checked_out_at' => $expiresAt->gt(now()) ? now() : $expiresAt,
                ]);
            }
        }
    }

    private function resolveExpiryTime(CheckIn $checkIn): Carbon
    {
        $checkedInAt = $checkIn->checked_in_at ?? now();
        $date = $checkedInAt->toDateString();

        $booking = Booking::where('business_id', $checkIn->business_id)
            ->where('branch_id', $checkIn->branch_id)
            ->where('customer_id', $checkIn->customer_id)
            ->whereDate('scheduled_date', $date)
            ->whereIn('status', ['confirmed', 'completed'])
            ->orderByDesc('end_time')
            ->first();

        if ($booking && $booking->end_time && $booking->end_time->gt($checkedInAt)) {
            return $booking->end_time;
        }

        $usage = ServiceUsage::with('service:id,duration_minutes')
            ->where('business_id', $checkIn->business_id)
            ->where('branch_id', $checkIn->branch_id)
            ->where('customer_id', $checkIn->customer_id)
            ->whereDate('used_at', $date)
            ->latest('used_at')
            ->first();

        if ($usage?->service?->duration_minutes) {
            return $checkedInAt->copy()->addMinutes((int) $usage->service->duration_minutes);
        }

        $trx = Transaction::with(['items' => fn ($q) => $q->whereNotNull('service_id')])
            ->where('business_id', $checkIn->business_id)
            ->where('branch_id', $checkIn->branch_id)
            ->where('customer_id', $checkIn->customer_id)
            ->whereDate('created_at', $date)
            ->latest('created_at')
            ->first();

        $serviceId = $trx?->items?->first()?->service_id;
        if ($serviceId) {
            $duration = Service::where('id', $serviceId)->value('duration_minutes');
            if ($duration) {
                return $checkedInAt->copy()->addMinutes((int) $duration);
            }
        }

        $defaultDuration = (int) (Service::where('business_id', $checkIn->business_id)
            ->where('is_active', true)
            ->max('duration_minutes') ?: 60);

        return $checkedInAt->copy()->addMinutes($defaultDuration);
    }
}
