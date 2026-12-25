<?php

namespace App\Modules\Customers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Businesses\Models\Business;
use App\Modules\Customers\Models\BusinessCustomer;
use App\Modules\Customers\Models\Customer;
use App\Modules\Dashboard\Models\Notification;
use App\Modules\Memberships\Models\Membership;
use App\Modules\Packages\Models\Package;
use App\Modules\Resources\Models\Resource;
use App\Modules\Services\Models\Service;
use App\Modules\ServiceUsages\Models\ServiceUsage;
use App\Modules\Sports\Models\Sport;
use App\Modules\Transactions\Models\Transaction;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerPortalController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly BookingService $bookingService)
    {
    }

    public function businesses(Request $request): JsonResponse
    {
        $customer = $this->resolveCustomer($request);

        $joinedIds = BusinessCustomer::where('customer_id', $customer->id)
            ->where('status', 'active')
            ->pluck('business_id')
            ->all();

        $businesses = Business::with('branches:id,business_id,name,city,address')
            ->whereIn('id', $joinedIds)
            ->orderBy('name')
            ->get()
            ->map(fn ($b) => [
                'id' => $b->id,
                'name' => $b->name,
                'slug' => $b->slug,
                'logo_url' => $b->logo_url,
                'address' => $b->address,
                'is_joined' => true,
                'is_active' => $b->is_active,
                'subscription_status' => $b->subscription_status,
                'trial_ends_at' => $b->trial_ends_at?->toISOString(),
                'trial_days_remaining' => $b->getTrialDaysRemaining(),
                'is_accessible' => $b->isAccessible(),
                'branches' => $b->branches,
            ]);

        return $this->success($businesses);
    }

    public function businessCatalog(Request $request, int $businessId): JsonResponse
    {
        $customer = $this->resolveCustomer($request);
        $isJoined = BusinessCustomer::where('business_id', $businessId)
            ->where('customer_id', $customer->id)
            ->where('status', 'active')
            ->exists();

        if (! $isJoined) {
            return $this->error('Anda belum terdaftar sebagai pelanggan di tempat usaha ini.', 403);
        }

        $business = Business::with(['branches' => function ($q) {
            $q->select('id', 'business_id', 'name', 'city', 'address', 'is_active', 'subscription_status', 'trial_ends_at')
                ->where('is_active', true)
                ->where(function ($sq) {
                    $sq->where('subscription_status', 'active')
                        ->orWhere(function ($tq) {
                            $tq->where('subscription_status', 'trial')
                                ->where('trial_ends_at', '>', now());
                        });
                });
        }])->findOrFail($businessId);

        if (! $business->isAccessible()) {
            $message = $business->subscription_status === 'expired'
                ? 'Masa trial tempat usaha ini telah berakhir. Silakan hubungi manajemen untuk info langganan.'
                : 'Tempat usaha ini sedang tidak tersedia.';

            return $this->error($message, 403, [
                'subscription_status' => $business->subscription_status,
                'trial_ends_at' => $business->trial_ends_at?->toISOString(),
                'trial_days_remaining' => $business->getTrialDaysRemaining(),
            ]);
        }

        $sports = Sport::where('business_id', $businessId)->where('is_active', true)->get();
        $services = Service::with(['sport:id,name,color,icon', 'resources:id,name,branch_id'])
            ->where('business_id', $businessId)
            ->where('is_active', true)
            ->get();
        $resources = Resource::where('business_id', $businessId)->where('status', 'available')->get();
        $packages = Package::with('items.service:id,name')
            ->where('business_id', $businessId)
            ->where('is_active', true)
            ->get();

        return $this->success([
            'business' => $business,
            'sports' => $sports,
            'services' => $services,
            'resources' => $resources,
            'packages' => $packages,
        ]);
    }

    public function createBooking(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'business_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.service_id' => ['required', 'integer'],
            'items.*.resource_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1'],
            'items.*.start_time' => ['required', 'date'],
            'items.*.end_time' => ['nullable', 'date'],
        ]);

        $customer = $this->resolveCustomer($request);
        $isJoined = BusinessCustomer::where('business_id', (int) $validated['business_id'])
            ->where('customer_id', $customer->id)
            ->where('status', 'active')
            ->exists();

        if (! $isJoined) {
            return $this->error('Anda belum terdaftar sebagai pelanggan di tempat usaha ini.', 403);
        }

        $booking = $this->bookingService->createBooking(
            businessId: (int) $validated['business_id'],
            branchId: (int) $validated['branch_id'],
            customerId: $customer->id,
            items: $validated['items'],
            source: 'customer_app',
            createdBy: $request->user()->id,
            notes: $validated['notes'] ?? null
        );

        return $this->created($booking, 'Reservasi berhasil dikirim dan menunggu konfirmasi.');
    }

    public function bookings(Request $request): JsonResponse
    {
        $customer = $this->resolveCustomer($request);
        app(\App\Modules\Bookings\Services\BookingService::class)->completePastBookings(null, $customer->id);
        $items = Booking::with(['business:id,name', 'branch:id,name', 'items.service:id,name', 'items.resource:id,name'])
            ->where('customer_id', $customer->id)
            ->orderByDesc('start_time')
            ->paginate($request->integer('per_page', 15));

        return $this->success($items);
    }

    public function memberships(Request $request): JsonResponse
    {
        $customer = $this->resolveCustomer($request);
        $items = Membership::with(['business:id,name', 'package:id,name,package_type', 'usages.service:id,name'])
            ->where('customer_id', $customer->id)
            ->orderByDesc('starts_at')
            ->get();

        return $this->success($items);
    }

    public function serviceUsages(Request $request): JsonResponse
    {
        $customer = $this->resolveCustomer($request);
        $items = ServiceUsage::with(['business:id,name', 'branch:id,name', 'service:id,name', 'sport:id,name,color'])
            ->where('customer_id', $customer->id)
            ->orderByDesc('used_at')
            ->paginate($request->integer('per_page', 15));

        return $this->success($items);
    }

    public function transactions(Request $request): JsonResponse
    {
        $customer = $this->resolveCustomer($request);
        $items = Transaction::with(['business:id,name', 'branch:id,name', 'items', 'payments'])
            ->where('customer_id', $customer->id)
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 15));

        return $this->success($items);
    }

    public function notifications(Request $request): JsonResponse
    {
        $items = Notification::where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->limit(30)
            ->get();

        return $this->success($items);
    }

    private function resolveCustomer(Request $request): Customer
    {
        $user = $request->user();

        return $user->customer ?? Customer::create([
            'user_id' => $user->id,
            'full_name' => $user->name,
            'phone' => $user->phone,
        ]);
    }
}
