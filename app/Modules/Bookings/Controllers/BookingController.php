<?php

namespace App\Modules\Bookings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Services\BookingService;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly BookingService $bookingService,
        private readonly BusinessContext $context
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $this->bookingService->completePastBookings($this->context->businessId());

        $query = Booking::with(['customer:id,full_name,phone', 'branch:id,name', 'items.service:id,name,sport_id', 'items.resource:id,name'])
            ->withExists(['transactions as is_paid' => fn ($q) => $q->where('status', 'paid')])
            ->where('business_id', $this->context->businessId());

        if ($branchId = ($this->context->branchId() ?? $request->integer('branch_id'))) {
            $query->where('branch_id', $branchId);
        }
        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }
        if ($date = $request->string('date')->toString()) {
            $query->whereDate('scheduled_date', $date);
        }
        if ($sportId = $request->integer('sport_id')) {
            $query->whereHas('items', fn ($q) => $q->where('sport_id', $sportId));
        }

        return $this->success($query->orderByDesc('start_time')->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'customer_id' => ['required', 'integer'],
            'booking_source' => ['nullable', 'in:customer_app,staff_walk_in,admin'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.service_id' => ['required', 'integer'],
            'items.*.resource_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1'],
            'items.*.start_time' => ['required', 'date'],
            'items.*.end_time' => ['nullable', 'date'],
        ]);

        $branchId = $this->context->branchId() ?? ($validated['branch_id'] ?? null);
        if (! $branchId) {
            return $this->error('Cabang wajib dipilih.', 422);
        }

        $booking = $this->bookingService->createBooking(
            businessId: $this->context->businessId(),
            branchId: (int) $branchId,
            customerId: (int) $validated['customer_id'],
            items: $validated['items'],
            source: $validated['booking_source'] ?? 'staff_walk_in',
            createdBy: $request->user()->id,
            notes: $validated['notes'] ?? null
        );

        return $this->created($booking, 'Booking berhasil dibuat.');
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,confirmed,cancelled,completed,no_show'],
            'cancelled_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $query = Booking::where('business_id', $this->context->businessId())->where('id', $id);
        if ($branchId = $this->context->branchId()) {
            $query->where('branch_id', $branchId);
        }
        $booking = $query->firstOrFail();

        $updated = $this->bookingService->updateStatus($booking, $validated['status'], $validated['cancelled_reason'] ?? null);

        return $this->success($updated, 'Status booking berhasil diperbarui.');
    }

    public function checkAvailability(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'service_id' => ['required', 'integer'],
            'resource_id' => ['nullable', 'integer'],
            'start_time' => ['required', 'date'],
            'end_time' => ['nullable', 'date'],
            'exclude_booking_id' => ['nullable', 'integer'],
        ]);

        $branchId = $this->context->branchId() ?? ($validated['branch_id'] ?? null);
        if (! $branchId) {
            return $this->error('Cabang wajib dipilih.', 422);
        }

        $result = $this->bookingService->checkAvailability(
            businessId: $this->context->businessId(),
            branchId: (int) $branchId,
            serviceId: (int) $validated['service_id'],
            startTime: $validated['start_time'],
            endTime: $validated['end_time'] ?? null,
            resourceId: isset($validated['resource_id']) ? (int) $validated['resource_id'] : null,
            excludeBookingId: isset($validated['exclude_booking_id']) ? (int) $validated['exclude_booking_id'] : null
        );

        return $this->success($result);
    }
}
