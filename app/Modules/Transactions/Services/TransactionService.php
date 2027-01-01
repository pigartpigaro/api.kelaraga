<?php

namespace App\Modules\Transactions\Services;

use App\Modules\Bookings\Models\Booking;
use App\Modules\Memberships\Services\MembershipService;
use App\Modules\Packages\Models\Package;
use App\Modules\Products\Models\Product;
use App\Modules\Services\Models\Service;
use App\Modules\Transactions\Models\Payment;
use App\Modules\Transactions\Models\Refund;
use App\Modules\Transactions\Models\Transaction;
use App\Shared\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TransactionService
{
    public function __construct(private readonly MembershipService $membershipService)
    {
    }

    public function createTransaction(
        int $businessId,
        int $branchId,
        ?int $customerId,
        ?int $bookingId,
        array $items,
        array $payments = [],
        float $discountAmount = 0,
        float $taxAmount = 0,
        ?int $cashierId = null,
        ?string $notes = null
    ): Transaction {
        return DB::transaction(function () use (
            $businessId,
            $branchId,
            $customerId,
            $bookingId,
            $items,
            $payments,
            $discountAmount,
            $taxAmount,
            $cashierId,
            $notes
        ) {
            if ($bookingId) {
                Booking::where('business_id', $businessId)->findOrFail($bookingId);
            }

            $subtotal = 0;
            $preparedItems = [];

            // First pass: validate all items, lock products with stock tracking
            $productsToDecrement = [];

            foreach ($items as $item) {
                $itemType = $item['item_type'];
                $quantity = (int) ($item['quantity'] ?? 1);
                $itemDiscount = (float) ($item['discount_amount'] ?? 0);

                $serviceId = null;
                $packageId = null;
                $productId = null;
                $sportId = null;
                $sportName = null;
                $itemName = $item['item_name'] ?? 'Item';
                $unitPrice = (float) ($item['unit_price'] ?? 0);

                if (! empty($item['service_id'])) {
                    $service = Service::with('sport')->where('business_id', $businessId)->findOrFail($item['service_id']);
                    $serviceId = $service->id;
                    $sportId = $service->sport_id;
                    $sportName = $service->sport?->name;
                    $itemName = $service->name;
                    $unitPrice = (float) ($item['unit_price'] ?? $service->price);
                } elseif (! empty($item['package_id'])) {
                    $package = Package::with('items.service.sport')->where('business_id', $businessId)->findOrFail($item['package_id']);
                    $packageId = $package->id;
                    $firstSvc = $package->items->first()?->service;
                    $sportId = $firstSvc?->sport_id;
                    $sportName = $firstSvc?->sport?->name;
                    $itemName = $package->name;
                    $unitPrice = (float) ($item['unit_price'] ?? $package->price);
                } elseif (! empty($item['product_id'])) {
                    // Lock product row for the duration of transaction to prevent race conditions
                    $product = Product::where('business_id', $businessId)->lockForUpdate()->findOrFail($item['product_id']);
                    if ($product->track_stock && $product->stock < $quantity) {
                        throw ValidationException::withMessages([
                            'items' => ["Stok {$product->name} tidak mencukupi (tersisa {$product->stock})."],
                        ]);
                    }
                    $productId = $product->id;
                    $itemName = $product->name;
                    $unitPrice = (float) ($item['unit_price'] ?? $product->price);

                    // Track products that need stock decrement after validation
                    if ($product->track_stock) {
                        $productsToDecrement[] = [
                            'product' => $product,
                            'quantity' => $quantity,
                        ];
                    }
                }

                $lineSubtotal = max(0, ($unitPrice * $quantity) - $itemDiscount);
                $subtotal += $lineSubtotal;

                $preparedItems[] = [
                    'item_type' => $itemType,
                    'service_id' => $serviceId,
                    'package_id' => $packageId,
                    'product_id' => $productId,
                    'sport_id' => $sportId,
                    'sport_name' => $sportName,
                    'item_name' => $itemName,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'discount_amount' => $itemDiscount,
                    'subtotal' => $lineSubtotal,
                ];
            }

            $totalAmount = max(0, $subtotal - $discountAmount + $taxAmount);
            $paidTotal = collect($payments)->sum(fn ($p) => (float) $p['amount']);

            if ($paidTotal > $totalAmount + 0.01) {
                throw ValidationException::withMessages([
                    'payments' => ['Total pembayaran melebihi total tagihan.'],
                ]);
            }

            $status = 'pending';
            $paidAt = null;
            if ($paidTotal >= $totalAmount && $totalAmount > 0) {
                $status = 'paid';
                $paidAt = now();
            } elseif ($paidTotal > 0) {
                $status = 'partial';
            } elseif ($totalAmount == 0.0) {
                $status = 'paid';
                $paidAt = now();
            }

            // Membership enrollment should only happen on genuinely paid transactions,
            // not on zero-amount transactions (which could be freebies/complimentary).
            $shouldEnrollMembership = $status === 'paid' && $paidTotal > 0;

            $transaction = Transaction::create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'customer_id' => $customerId,
                'booking_id' => $bookingId,
                'invoice_number' => 'INV-' . now()->format('Ymd') . '-' . strtoupper(Str::random(5)),
                'status' => $status,
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'paid_amount' => $paidTotal,
                'cashier_id' => $cashierId,
                'notes' => $notes,
                'paid_at' => $paidAt,
            ]);

            if ($bookingId && $status === 'paid') {
                \App\Modules\Bookings\Models\Booking::where('id', $bookingId)
                    ->where('business_id', $businessId)
                    ->where('status', 'pending')
                    ->update(['status' => 'confirmed']);
            }

            foreach ($preparedItems as $pi) {
                $transaction->items()->create($pi);

                if ($pi['package_id'] && $customerId && $shouldEnrollMembership) {
                    $this->membershipService->enroll($customerId, $pi['package_id'], (int) ($pi['quantity'] ?? 1));
                }
            }

            // Now decrement stock for products (after all validations pass and transaction created)
            foreach ($productsToDecrement as $p) {
                $p['product']->decrement('stock', $p['quantity']);
            }

            foreach ($payments as $p) {
                Payment::create([
                    'business_id' => $businessId,
                    'transaction_id' => $transaction->id,
                    'payment_method' => $p['payment_method'],
                    'amount' => $p['amount'],
                    'reference_number' => $p['reference_number'] ?? null,
                    'status' => 'success',
                    'paid_at' => now(),
                    'received_by' => $cashierId,
                    'notes' => $p['notes'] ?? null,
                ]);
            }

            ActivityLogger::log(
                action: 'transaction.created',
                businessId: $businessId,
                branchId: $branchId,
                userId: $cashierId,
                subjectType: Transaction::class,
                subjectId: $transaction->id,
                properties: ['total_amount' => $totalAmount, 'status' => $status]
            );

            return $transaction->load(['customer', 'branch', 'items', 'payments', 'cashier:id,name']);
        });
    }

    public function addPayment(Transaction $transaction, array $paymentData, ?int $cashierId = null): Transaction
    {
        return DB::transaction(function () use ($transaction, $paymentData, $cashierId) {
            $locked = Transaction::lockForUpdate()->findOrFail($transaction->id);

            if (in_array($locked->status, ['paid', 'refunded', 'void'], true)) {
                throw ValidationException::withMessages(['status' => ['Transaksi tidak dapat menerima pembayaran tambahan.']]);
            }

            $amount = (float) $paymentData['amount'];
            $remaining = (float) $locked->total_amount - (float) $locked->paid_amount;

            if ($amount <= 0 || $amount > $remaining + 0.01) {
                throw ValidationException::withMessages(['amount' => ['Nominal pembayaran tidak valid atau melebihi sisa tagihan.']]);
            }

            Payment::create([
                'business_id' => $locked->business_id,
                'transaction_id' => $locked->id,
                'payment_method' => $paymentData['payment_method'],
                'amount' => $amount,
                'reference_number' => $paymentData['reference_number'] ?? null,
                'status' => 'success',
                'paid_at' => now(),
                'received_by' => $cashierId,
            ]);

            $newPaid = (float) $locked->paid_amount + $amount;
            $isPaid = $newPaid >= (float) $locked->total_amount;

            $locked->update([
                'paid_amount' => $newPaid,
                'status' => $isPaid ? 'paid' : 'partial',
                'paid_at' => $isPaid ? now() : $locked->paid_at,
            ]);

            return $locked->fresh(['customer', 'branch', 'items', 'payments', 'refunds']);
        });
    }

    public function refund(Transaction $transaction, float $amount, string $reason, int $refundedBy): Transaction
    {
        return DB::transaction(function () use ($transaction, $amount, $reason, $refundedBy) {
            $locked = Transaction::lockForUpdate()->findOrFail($transaction->id);

            $alreadyRefunded = (float) $locked->refunds()->sum('amount');
            $maxRefundable = (float) $locked->paid_amount - $alreadyRefunded;

            if ($amount <= 0 || $amount > $maxRefundable + 0.01) {
                throw ValidationException::withMessages(['amount' => ['Nominal refund melebihi jumlah yang dapat dikembalikan.']]);
            }

            Refund::create([
                'business_id' => $locked->business_id,
                'transaction_id' => $locked->id,
                'amount' => $amount,
                'reason' => $reason,
                'refunded_by' => $refundedBy,
                'refunded_at' => now(),
            ]);

            if (($alreadyRefunded + $amount) >= (float) $locked->paid_amount) {
                $locked->update(['status' => 'refunded']);
            }

            ActivityLogger::log(
                action: 'transaction.refunded',
                businessId: $locked->business_id,
                branchId: $locked->branch_id,
                userId: $refundedBy,
                subjectType: Transaction::class,
                subjectId: $locked->id,
                properties: ['amount' => $amount, 'reason' => $reason]
            );

            return $locked->fresh(['customer', 'branch', 'items', 'payments', 'refunds']);
        });
    }
}
