<?php

namespace App\Modules\Memberships\Services;

use App\Modules\Customers\Models\BusinessCustomer;
use App\Modules\Memberships\Models\Membership;
use App\Modules\Memberships\Models\MembershipUsage;
use App\Modules\Packages\Models\Package;
use App\Modules\Services\Models\Service;
use App\Shared\Services\BusinessContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MembershipService
{
    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function enroll(int $customerId, int $packageId, int $quantity = 1): Membership
    {
        $quantity = max(1, $quantity);
        $businessId = $this->context->businessId();

        BusinessCustomer::where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->firstOrFail();

        $package = Package::with('sport:id,name')
            ->where('business_id', $businessId)
            ->where('is_active', true)
            ->findOrFail($packageId);

        // Tandai membership yang sudah lewat masa aktif sebagai expired
        Membership::where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<', now())
            ->update(['status' => 'expired']);

        $activeQuery = Membership::with('package:id,name,sport_id')
            ->where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn ($q) => $q->whereNull('remaining_sessions')->orWhere('remaining_sessions', '>', 0));

        if ($package->sport_id) {
            $activeQuery->whereHas('package', fn ($pq) => $pq->where('sport_id', $package->sport_id));
        } else {
            $activeQuery->where('package_id', $package->id);
        }

        $existingActive = $activeQuery->first();

        if ($existingActive) {
            $until = $existingActive->ends_at
                ? ' hingga ' . $existingActive->ends_at->format('d M Y')
                : '';
            $existingName = $existingActive->package?->name ?? $package->name;
            $sportInfo = $package->sport?->name ? " untuk olahraga {$package->sport->name}" : '';
            throw ValidationException::withMessages([
                'package_id' => ["Pelanggan masih memiliki paket aktif{$sportInfo} ({$existingName}{$until})."],
            ]);
        }

        $startsAt = now();
        $endsAt = $package->validity_days ? $startsAt->copy()->addDays($package->validity_days * $quantity) : null;
        $totalSessions = $package->total_sessions !== null ? $package->total_sessions * $quantity : null;

        return Membership::create([
            'business_id' => $businessId,
            'customer_id' => $customerId,
            'package_id' => $package->id,
            'status' => 'active',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'remaining_sessions' => $totalSessions,
        ])->load(['customer', 'package']);
    }

    public function consumeSession(Membership $membership, int $serviceId, int $sessions = 1, ?int $serviceUsageId = null, ?string $notes = null): MembershipUsage
    {
        return DB::transaction(function () use ($membership, $serviceId, $sessions, $serviceUsageId, $notes) {
            $locked = Membership::lockForUpdate()->findOrFail($membership->id);

            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['membership' => ['Membership tidak aktif (' . $locked->status . ').']]);
            }

            if ($locked->ends_at && $locked->ends_at->isPast()) {
                $locked->update(['status' => 'expired']);
                throw ValidationException::withMessages(['membership' => ['Masa aktif membership telah berakhir.']]);
            }

            Service::where('business_id', $locked->business_id)->findOrFail($serviceId);

            if ($locked->remaining_sessions !== null) {
                if ($locked->remaining_sessions < $sessions) {
                    throw ValidationException::withMessages(['membership' => ['Sisa sesi membership tidak mencukupi.']]);
                }

                $newRemaining = $locked->remaining_sessions - $sessions;
                $locked->update([
                    'remaining_sessions' => $newRemaining,
                    'status' => $newRemaining === 0 ? 'exhausted' : 'active',
                ]);
            }

            return MembershipUsage::create([
                'business_id' => $locked->business_id,
                'membership_id' => $locked->id,
                'service_id' => $serviceId,
                'service_usage_id' => $serviceUsageId,
                'sessions_used' => $sessions,
                'used_at' => now(),
                'notes' => $notes,
            ]);
        });
    }
}
