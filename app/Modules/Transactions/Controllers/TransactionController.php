<?php

namespace App\Modules\Transactions\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Transactions\Services\TransactionService;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly TransactionService $transactionService,
        private readonly BusinessContext $context
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Transaction::with(['customer:id,full_name,phone', 'branch:id,name', 'items', 'payments', 'cashier:id,name'])
            ->where('business_id', $this->context->businessId());

        if ($branchId = ($this->context->branchId() ?? $request->integer('branch_id'))) {
            $query->where('branch_id', $branchId);
        }
        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }
        if ($sportId = $request->integer('sport_id')) {
            $query->whereHas('items', fn ($q) => $q->where('sport_id', $sportId));
        }

        return $this->success($query->orderByDesc('created_at')->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'booking_id' => ['nullable', 'integer'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_type' => ['required', 'in:service,package,product,membership,booking,other'],
            'items.*.service_id' => ['nullable', 'integer'],
            'items.*.package_id' => ['nullable', 'integer'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.item_name' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['integer', 'min:1'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'payments' => ['nullable', 'array'],
            'payments.*.payment_method' => ['required_with:payments', 'in:cash,qris,transfer,card,ewallet,other'],
            'payments.*.amount' => ['required_with:payments', 'numeric', 'min:0.01'],
            'payments.*.reference_number' => ['nullable', 'string', 'max:100'],
        ]);

        $businessId = $this->context->businessId();
        $business = \App\Modules\Businesses\Models\Business::findOrFail($businessId);

        // Cek trial/accessibility business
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

        $branchId = $this->context->branchId() ?? ($validated['branch_id'] ?? null);
        if (! $branchId) {
            return $this->error('Cabang wajib dipilih.', 422);
        }

        $transaction = $this->transactionService->createTransaction(
            businessId: $this->context->businessId(),
            branchId: (int) $branchId,
            customerId: $validated['customer_id'] ?? null,
            bookingId: $validated['booking_id'] ?? null,
            items: $validated['items'],
            payments: $validated['payments'] ?? [],
            discountAmount: (float) ($validated['discount_amount'] ?? 0),
            taxAmount: (float) ($validated['tax_amount'] ?? 0),
            cashierId: $request->user()->id,
            notes: $validated['notes'] ?? null
        );

        return $this->created($transaction, 'Transaksi berhasil dibuat.');
    }

    public function show(int $id): JsonResponse
    {
        $query = Transaction::with(['business', 'branch', 'customer', 'items', 'payments', 'refunds', 'cashier:id,name'])
            ->where('business_id', $this->context->businessId())
            ->where('id', $id);

        if ($branchId = $this->context->branchId()) {
            $query->where('branch_id', $branchId);
        }

        return $this->success($query->firstOrFail());
    }

    public function addPayment(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'in:cash,qris,transfer,card,ewallet,other'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reference_number' => ['nullable', 'string', 'max:100'],
        ]);

        $transaction = Transaction::where('business_id', $this->context->businessId())->findOrFail($id);
        $updated = $this->transactionService->addPayment($transaction, $validated, $request->user()->id);

        return $this->success($updated, 'Pembayaran berhasil ditambahkan.');
    }

    public function refund(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $transaction = Transaction::where('business_id', $this->context->businessId())->findOrFail($id);
        $updated = $this->transactionService->refund($transaction, (float) $validated['amount'], $validated['reason'], $request->user()->id);

        return $this->success($updated, 'Refund berhasil diproses.');
    }
}
