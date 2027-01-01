<?php

namespace App\Modules\Bookings\Services;

use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingItem;
use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Businesses\Models\Business;
use App\Modules\Customers\Models\BusinessCustomer;
use App\Modules\Resources\Models\Resource;
use App\Modules\Services\Models\Service;
use App\Modules\Transactions\Models\Transaction;
use App\Shared\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function completePastBookings(?int $businessId = null, ?int $customerId = null): int
    {
        $query = Booking::whereIn('status', ['pending', 'confirmed'])
            ->whereNotNull('end_time')
            ->where('end_time', '<', now());

        if ($businessId) {
            $query->where('business_id', $businessId);
        }
        if ($customerId) {
            $query->where('customer_id', $customerId);
        }

        return $query->update(['status' => 'completed']);
    }

    public function createBooking(
        int $businessId,
        int $branchId,
        int $customerId,
        array $items,
        string $source = 'staff_walk_in',
        ?int $createdBy = null,
        ?string $notes = null
    ): Booking {
        return DB::transaction(function () use ($businessId, $branchId, $customerId, $items, $source, $createdBy, $notes) {
            BusinessBranch::where('business_id', $businessId)->where('is_active', true)->findOrFail($branchId);

            $business = Business::findOrFail($businessId);
            $this->completePastBookings($businessId);

            // Cek trial/accessibility business
            if (! $business->isAccessible()) {
                $message = $business->subscription_status === 'expired'
                    ? 'Masa trial tempat usaha ini telah berakhir. Silakan hubungi manajemen untuk info langganan.'
                    : 'Tempat usaha ini sedang tidak tersedia.';

                throw ValidationException::withMessages([
                    'business_id' => [$message],
                    'subscription_status' => $business->subscription_status,
                    'trial_ends_at' => $business->trial_ends_at?->toISOString(),
                    'trial_days_remaining' => $business->getTrialDaysRemaining(),
                ]);
            }

            BusinessCustomer::firstOrCreate(
                ['business_id' => $businessId, 'customer_id' => $customerId],
                [
                    'member_code' => BusinessCustomer::generateMemberCode($business, $customerId),
                    'status' => 'active',
                    'joined_at' => now(),
                ]
            );

            $totalAmount = 0;
            $preparedItems = [];
            $earliestStart = null;
            $latestEnd = null;

            foreach ($items as $item) {
                $service = Service::with('sport')
                    ->where('business_id', $businessId)
                    ->where('is_active', true)
                    ->findOrFail($item['service_id']);

                $startTime = Carbon::parse($item['start_time']);
                if ($startTime->lt(now()->startOfDay())) {
                    throw ValidationException::withMessages(['start_time' => ['Tanggal reservasi tidak boleh sebelum hari ini.']]);
                }
                $endTime = isset($item['end_time'])
                    ? Carbon::parse($item['end_time'])
                    : $startTime->copy()->addMinutes($service->duration_minutes);

                if ($endTime->lte($startTime)) {
                    throw ValidationException::withMessages(['end_time' => ['Waktu selesai harus setelah waktu mulai.']]);
                }

                $resourceId = $item['resource_id'] ?? null;
                if ($service->requires_resource && ! $resourceId) {
                    throw ValidationException::withMessages(['resource_id' => ["Layanan {$service->name} memerlukan pemilihan fasilitas/resource."]]);
                }

                if ($resourceId) {
                    $resource = Resource::where('business_id', $businessId)
                        ->where('branch_id', $branchId)
                        ->where('status', 'available')
                        ->lockForUpdate()
                        ->findOrFail($resourceId);

                    $hasConflict = BookingItem::where('resource_id', $resource->id)
                        ->whereHas('booking', fn ($q) => $q->whereIn('status', ['pending', 'confirmed']))
                        ->where('start_time', '<', $endTime)
                        ->where('end_time', '>', $startTime)
                        ->lockForUpdate()
                        ->exists();

                    if ($hasConflict) {
                        throw ValidationException::withMessages([
                            'resource_id' => ["Fasilitas {$resource->name} sudah dibooking pada rentang waktu {$startTime->format('H:i')} - {$endTime->format('H:i')}."],
                        ]);
                    }
                }

                $quantity = (int) ($item['quantity'] ?? 1);
                $unitPrice = (float) $service->price;
                $subtotal = $unitPrice * $quantity;
                $totalAmount += $subtotal;

                $earliestStart = $earliestStart ? min($earliestStart, $startTime) : $startTime;
                $latestEnd = $latestEnd ? max($latestEnd, $endTime) : $endTime;

                $preparedItems[] = [
                    'service_id' => $service->id,
                    'sport_id' => $service->sport_id,
                    'sport_name' => $service->sport?->name ?? 'General',
                    'resource_id' => $resourceId,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                ];
            }

            $booking = Booking::create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'customer_id' => $customerId,
                'booking_code' => 'BK-' . now()->format('Ymd') . '-' . strtoupper(Str::random(5)),
                'booking_source' => $source,
                'status' => $source === 'customer_app' ? 'pending' : 'confirmed',
                'scheduled_date' => $earliestStart->toDateString(),
                'start_time' => $earliestStart,
                'end_time' => $latestEnd,
                'total_amount' => $totalAmount,
                'notes' => $notes,
                'created_by' => $createdBy,
            ]);

            foreach ($preparedItems as $pi) {
                $booking->items()->create($pi);
            }

            ActivityLogger::log(
                action: 'booking.created',
                businessId: $businessId,
                branchId: $branchId,
                userId: $createdBy,
                subjectType: Booking::class,
                subjectId: $booking->id
            );

            return $booking->load(['customer', 'branch', 'items.service', 'items.resource']);
        });
    }

    public function updateStatus(Booking $booking, string $status, ?string $reason = null): Booking
    {
        if (in_array($booking->status, ['completed', 'cancelled', 'no_show'], true)) {
            throw ValidationException::withMessages([
                'status' => ['Status reservasi yang sudah selesai atau dibatalkan tidak dapat diubah lagi.'],
            ]);
        }

        if ($status === 'cancelled') {
            $hasPaidTransaction = Transaction::where('booking_id', $booking->id)
                ->where('status', 'paid')
                ->exists();
            if ($hasPaidTransaction) {
                throw ValidationException::withMessages([
                    'status' => ['Reservasi yang sudah memiliki pembayaran tidak dapat dibatalkan.'],
                ]);
            }
        }

        $booking->update([
            'status' => $status,
            'cancelled_reason' => $status === 'cancelled' ? $reason : $booking->cancelled_reason,
        ]);

        return $booking->fresh(['customer', 'branch', 'items.service', 'items.resource']);
    }

    public function checkAvailability(
        int $businessId,
        int $branchId,
        int $serviceId,
        string $startTime,
        ?string $endTime = null,
        ?int $resourceId = null,
        ?int $excludeBookingId = null
    ): array {
        BusinessBranch::where('business_id', $businessId)->where('is_active', true)->findOrFail($branchId);
        $this->completePastBookings($businessId);

        $service = Service::where('business_id', $businessId)
            ->where('is_active', true)
            ->findOrFail($serviceId);

        $start = Carbon::parse($startTime);
        if ($start->lt(now()->startOfDay())) {
            throw ValidationException::withMessages(['start_time' => ['Tidak dapat memeriksa slot untuk tanggal sebelum hari ini.']]);
        }
        $end = $endTime
            ? Carbon::parse($endTime)
            : $start->copy()->addMinutes($service->duration_minutes);

        if ($end->lte($start)) {
            throw ValidationException::withMessages(['end_time' => ['Waktu selesai harus setelah waktu mulai.']]);
        }

        $overlappingItems = BookingItem::with(['booking.customer:id,full_name', 'resource:id,name'])
            ->whereHas('booking', function ($q) use ($businessId, $branchId, $excludeBookingId) {
                $q->where('business_id', $businessId)
                    ->where('branch_id', $branchId)
                    ->whereIn('status', ['pending', 'confirmed']);
                if ($excludeBookingId) {
                    $q->where('id', '!=', $excludeBookingId);
                }
            })
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->get();

        $resources = Resource::where('business_id', $businessId)
            ->where('branch_id', $branchId)
            ->where('status', 'available')
            ->when($service->sport_id, fn ($q) => $q->where(fn ($sq) => $sq->whereNull('sport_id')->orWhere('sport_id', $service->sport_id)))
            ->orderBy('name')
            ->get();

        $resourceAvailability = $resources->map(function ($res) use ($overlappingItems) {
            $conflicts = $overlappingItems->where('resource_id', $res->id)->map(fn ($item) => [
                'booking_id' => $item->booking_id,
                'booking_code' => $item->booking?->booking_code,
                'status' => $item->booking?->status,
                'customer_name' => $item->booking?->customer?->full_name,
                'start_time' => $item->start_time?->format('H:i'),
                'end_time' => $item->end_time?->format('H:i'),
            ])->values()->all();

            return [
                'id' => $res->id,
                'name' => $res->name,
                'resource_type' => $res->resource_type,
                'capacity' => $res->capacity,
                'is_available' => count($conflicts) === 0,
                'conflicts' => $conflicts,
            ];
        })->values()->all();

        $selectedConflicts = [];
        if ($resourceId) {
            $matched = collect($resourceAvailability)->firstWhere('id', $resourceId);
            $isAvailable = $matched ? $matched['is_available'] : false;
            $selectedConflicts = $matched['conflicts'] ?? [];
        } elseif ($service->requires_resource) {
            $isAvailable = collect($resourceAvailability)->contains('is_available', true);
        } else {
            $isAvailable = true;
        }

        return [
            'available' => $isAvailable,
            'service' => [
                'id' => $service->id,
                'name' => $service->name,
                'duration_minutes' => $service->duration_minutes,
                'requires_resource' => $service->requires_resource,
            ],
            'start_time' => $start->format('Y-m-d H:i'),
            'end_time' => $end->format('Y-m-d H:i'),
            'resources' => $resourceAvailability,
            'conflicts' => $selectedConflicts,
        ];
    }
}
