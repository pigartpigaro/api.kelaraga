<?php

namespace App\Modules\Customers\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Bookings\Models\Booking;
use App\Modules\CheckIns\Models\CheckIn;
use App\Modules\CheckIns\Models\CustomerQrCode;
use App\Modules\Customers\Models\BusinessCustomer;
use App\Modules\Customers\Models\Customer;
use App\Modules\Memberships\Models\Membership;
use App\Modules\Transactions\Models\Transaction;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CustomerController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = BusinessCustomer::with(['customer.user:id,email', 'customer.activeQrCode:id,customer_id,token'])
            ->where('business_id', $this->context->businessId());

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($search = $request->string('search')->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('member_code', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($cq) => $cq->where('full_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%"));
            });
        }

        return $this->success($query->orderByDesc('joined_at')->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:80', 'alpha_dash'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:6'],
            'gender' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $businessId = $this->context->businessId();

        $bizCustomer = DB::transaction(function () use ($validated, $businessId) {
            $user = User::where('username', $validated['username'])->first();

            if (! $user) {
                if (! empty($validated['email']) && User::where('email', $validated['email'])->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'email' => ['Email tersebut sudah digunakan oleh akun lain.'],
                    ]);
                }

                $user = User::create([
                    'name' => $validated['full_name'],
                    'username' => $validated['username'],
                    'email' => $validated['email'] ?? null,
                    'phone' => $validated['phone'] ?? null,
                    'password' => Hash::make($validated['password'] ?? 'password'),
                    'is_active' => true,
                ]);
            }

            $customer = Customer::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'full_name' => $validated['full_name'],
                    'phone' => $validated['phone'] ?? null,
                    'gender' => $validated['gender'] ?? null,
                    'address' => $validated['address'] ?? null,
                ]
            );

            if (! $customer->activeQrCode) {
                CustomerQrCode::create([
                    'customer_id' => $customer->id,
                    'token' => bin2hex(random_bytes(24)),
                    'is_active' => true,
                    'issued_at' => now(),
                ]);
            }

            return BusinessCustomer::firstOrCreate(
                ['business_id' => $businessId, 'customer_id' => $customer->id],
                [
                    'member_code' => 'CUST-' . str_pad((string) $customer->id, 5, '0', STR_PAD_LEFT),
                    'status' => 'active',
                    'notes' => $validated['notes'] ?? null,
                    'joined_at' => now(),
                ]
            );
        });

        return $this->created($bizCustomer->load(['customer.user:id,email', 'customer.activeQrCode']), 'Pelanggan berhasil ditambahkan.');
    }

    public function show(int $customerId): JsonResponse
    {
        $businessId = $this->context->businessId();

        $bizCustomer = BusinessCustomer::with(['customer.user:id,email', 'customer.activeQrCode'])
            ->where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->firstOrFail();

        $checkIns = CheckIn::with('branch:id,name')
            ->where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->orderByDesc('checked_in_at')
            ->limit(10)
            ->get();

        $bookings = Booking::with(['branch:id,name', 'items.service:id,name'])
            ->where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->orderByDesc('scheduled_date')
            ->limit(10)
            ->get();

        $memberships = Membership::with('package:id,name,package_type')
            ->where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->orderByDesc('starts_at')
            ->get();

        $transactions = Transaction::with('items')
            ->where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        return $this->success([
            'profile' => $bizCustomer,
            'check_ins' => $checkIns,
            'bookings' => $bookings,
            'memberships' => $memberships,
            'transactions' => $transactions,
        ]);
    }

    public function update(Request $request, int $customerId): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive,suspended'],
        ]);

        $businessId = $this->context->businessId();

        $bizCustomer = DB::transaction(function () use ($validated, $businessId, $customerId) {
            $bizCustomer = BusinessCustomer::with('customer.user')
                ->where('business_id', $businessId)
                ->where('customer_id', $customerId)
                ->firstOrFail();

            $customer = $bizCustomer->customer;
            $user = $customer?->user;

            if ($user && array_key_exists('email', $validated) && $validated['email'] !== $user->email) {
                if (! empty($validated['email']) && User::where('email', $validated['email'])->where('id', '!=', $user->id)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'email' => ['Email tersebut sudah digunakan oleh akun lain.'],
                    ]);
                }
            }

            if ($user) {
                $user->update([
                    'name' => $validated['full_name'],
                    'email' => $validated['email'] ?? $user->email,
                    'phone' => $validated['phone'] ?? $user->phone,
                ]);
            }

            if ($customer) {
                $customer->update([
                    'full_name' => $validated['full_name'],
                    'phone' => $validated['phone'] ?? $customer->phone,
                ]);
            }

            $bizCustomer->update([
                'notes' => $validated['notes'] ?? $bizCustomer->notes,
                'status' => $validated['status'] ?? $bizCustomer->status,
            ]);

            return $bizCustomer->fresh(['customer.user:id,email', 'customer.activeQrCode']);
        });

        return $this->success($bizCustomer, 'Data pelanggan berhasil diperbarui.');
    }

    public function updateStatus(Request $request, int $customerId): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive,suspended'],
            'notes' => ['nullable', 'string'],
        ]);

        $bizCustomer = BusinessCustomer::where('business_id', $this->context->businessId())
            ->where('customer_id', $customerId)
            ->firstOrFail();

        $bizCustomer->update($validated);

        return $this->success($bizCustomer, 'Status pelanggan diperbarui.');
    }

    // ============ Super Admin Methods ============

    public function indexForSuperAdmin(Request $request, int $businessId): JsonResponse
    {
        $query = BusinessCustomer::with(['customer.user:id,email', 'customer.activeQrCode:id,customer_id,token'])
            ->where('business_id', $businessId);

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($search = $request->string('search')->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('member_code', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($cq) => $cq->where('full_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%"));
            });
        }

        return $this->success($query->orderByDesc('joined_at')->paginate($request->integer('per_page', 15)));
    }

    public function showForSuperAdmin(int $businessId, int $customerId): JsonResponse
    {
        $bizCustomer = BusinessCustomer::with(['customer.user:id,email', 'customer.activeQrCode'])
            ->where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->firstOrFail();

        $checkIns = CheckIn::with('branch:id,name')
            ->where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->orderByDesc('checked_in_at')
            ->limit(10)
            ->get();

        $bookings = Booking::with(['branch:id,name', 'items.service:id,name'])
            ->where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->orderByDesc('scheduled_date')
            ->limit(10)
            ->get();

        $memberships = Membership::with('package:id,name,package_type')
            ->where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->orderByDesc('starts_at')
            ->get();

        $transactions = Transaction::with('items')
            ->where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        return $this->success([
            'profile' => $bizCustomer,
            'check_ins' => $checkIns,
            'bookings' => $bookings,
            'memberships' => $memberships,
            'transactions' => $transactions,
        ]);
    }

    public function storeForSuperAdmin(Request $request, int $businessId): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:80', 'alpha_dash'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:6'],
            'gender' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $bizCustomer = DB::transaction(function () use ($validated, $businessId) {
            $user = User::where('username', $validated['username'])->first();

            if (! $user) {
                if (! empty($validated['email']) && User::where('email', $validated['email'])->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'email' => ['Email tersebut sudah digunakan oleh akun lain.'],
                    ]);
                }

                $user = User::create([
                    'name' => $validated['full_name'],
                    'username' => $validated['username'],
                    'email' => $validated['email'] ?? null,
                    'phone' => $validated['phone'] ?? null,
                    'password' => Hash::make($validated['password'] ?? 'password'),
                    'is_active' => true,
                ]);
            }

            $customer = Customer::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'full_name' => $validated['full_name'],
                    'phone' => $validated['phone'] ?? null,
                    'gender' => $validated['gender'] ?? null,
                    'address' => $validated['address'] ?? null,
                ]
            );

            if (! $customer->activeQrCode) {
                CustomerQrCode::create([
                    'customer_id' => $customer->id,
                    'token' => bin2hex(random_bytes(24)),
                    'is_active' => true,
                    'issued_at' => now(),
                ]);
            }

            return BusinessCustomer::firstOrCreate(
                ['business_id' => $businessId, 'customer_id' => $customer->id],
                [
                    'member_code' => 'CUST-' . str_pad((string) $customer->id, 5, '0', STR_PAD_LEFT),
                    'status' => 'active',
                    'notes' => $validated['notes'] ?? null,
                    'joined_at' => now(),
                ]
            );
        });

        return $this->created($bizCustomer->load(['customer.user:id,email', 'customer.activeQrCode']), 'Pelanggan berhasil ditambahkan.');
    }

    public function updateStatusForSuperAdmin(Request $request, int $businessId, int $customerId): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive,suspended'],
            'notes' => ['nullable', 'string'],
        ]);

        $bizCustomer = BusinessCustomer::where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->firstOrFail();

        $bizCustomer->update($validated);

        return $this->success($bizCustomer, 'Status pelanggan diperbarui.');
    }

    public function destroyForSuperAdmin(int $businessId, int $customerId): JsonResponse
    {
        $bizCustomer = BusinessCustomer::where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->firstOrFail();

        $bizCustomer->delete(); // Soft delete

        return $this->success(null, 'Pelanggan berhasil dihapus dari business ini.');
    }
}
