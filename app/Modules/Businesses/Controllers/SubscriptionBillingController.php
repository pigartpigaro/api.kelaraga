<?php

namespace App\Modules\Businesses\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Businesses\Models\Business;
use App\Modules\Businesses\Models\BusinessUser;
use App\Shared\Services\UdevBillingService;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionBillingController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly UdevBillingService $udevBillingService,
    ) {
    }

    public function plans(): JsonResponse
    {
        $result = $this->udevBillingService->getSubscriptionPlans();
        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Gagal mengambil paket langganan.',
            ], $result['http_status'] ?: 502);
        }

        return $this->success($result['data']);
    }

    public function preview(Request $request): JsonResponse
    {
        [$business, $errorResponse] = $this->resolveAuthorizedBusiness($request);
        if ($errorResponse) {
            return $errorResponse;
        }

        $validated = $request->validate([
            'subscription_plan_code' => ['required', 'string', 'max:100'],
            'period_count' => ['sometimes', 'integer', 'min:1', 'max:12'],
        ]);

        $result = $this->udevBillingService->previewInvoice(
            business: $business,
            planCode: $validated['subscription_plan_code'],
            periodCount: (int) ($validated['period_count'] ?? 1),
            owner: $request->user(),
        );

        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Gagal menghitung preview tagihan.',
            ], $result['http_status'] ?: 422);
        }

        return $this->success($result['data']);
    }

    public function checkout(Request $request): JsonResponse
    {
        [$business, $errorResponse] = $this->resolveAuthorizedBusiness($request);
        if ($errorResponse) {
            return $errorResponse;
        }

        $validated = $request->validate([
            'invoice_number' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9-]+$/'],
            'subscription_plan_code' => ['required_without:invoice_number', 'string', 'max:100'],
            'period_count' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'provider' => ['nullable', 'string', 'in:midtrans,dana'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'bank' => ['nullable', 'string', 'max:30'],
        ]);

        $invoiceNumber = $validated['invoice_number'] ?? null;

        if (! $invoiceNumber) {
            $invoiceResult = $this->udevBillingService->createInvoice(
                business: $business,
                planCode: $validated['subscription_plan_code'],
                periodCount: (int) ($validated['period_count'] ?? 1),
                owner: $request->user(),
            );

            if (! $invoiceResult['ok']) {
                return response()->json([
                    'success' => false,
                    'message' => $invoiceResult['message'] ?? 'Gagal menerbitkan invoice.',
                ], $invoiceResult['http_status'] ?: 422);
            }

            $invoiceNumber = (string) ($invoiceResult['data']['invoice_number'] ?? '');
            if ($invoiceNumber === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Nomor invoice tidak ditemukan dari UDEV.',
                ], 502);
            }
        }

        $checkoutResult = $this->udevBillingService->checkoutInvoice(
            business: $business,
            invoiceNumber: $invoiceNumber,
            provider: $validated['provider'] ?? 'dana',
            paymentMethod: $validated['payment_method'] ?? 'qris',
            bank: $validated['bank'] ?? null,
        );

        if (! $checkoutResult['ok']) {
            return response()->json([
                'success' => false,
                'message' => $checkoutResult['message'] ?? 'Gagal memulai pembayaran.',
            ], $checkoutResult['http_status'] ?: 422);
        }

        return $this->success($checkoutResult['data'], 'Instruksi pembayaran berhasil dibuat.');
    }

    public function showInvoice(Request $request, string $invoiceNumber): JsonResponse
    {
        [$business, $errorResponse] = $this->resolveAuthorizedBusiness($request);
        if ($errorResponse) {
            return $errorResponse;
        }

        $result = $this->udevBillingService->getInvoiceAndReconcile($business, $invoiceNumber);
        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Gagal mengecek status pembayaran.',
            ], $result['http_status'] ?: 502);
        }

        $freshBusiness = $business->fresh('branches');

        return $this->success([
            'invoice' => $result['data'],
            'applied' => (bool) ($result['applied'] ?? false),
            'business' => [
                'id' => $freshBusiness->id,
                'subscription_status' => $freshBusiness->subscription_status,
                'is_active' => (bool) $freshBusiness->is_active,
                'trial_ends_at' => $freshBusiness->trial_ends_at?->toISOString(),
            ],
        ]);
    }

    public function transactions(Request $request): JsonResponse
    {
        [$business, $errorResponse] = $this->resolveAuthorizedBusiness($request);
        if ($errorResponse) {
            return $errorResponse;
        }

        $result = $this->udevBillingService->getTransactionsAndReconcile($business);
        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Gagal memuat riwayat tagihan.',
            ], $result['http_status'] ?: 502);
        }

        return $this->success($result['data']);
    }

    /**
     * Validasi keanggotaan user terhadap X-Business-Id tanpa memblokir usaha yang sedang expired
     * agar pemilik usaha tetap bisa membayar perpanjangan langganan.
     *
     * @return array{0: Business|null, 1: JsonResponse|null}
     */
    private function resolveAuthorizedBusiness(Request $request): array
    {
        $user = $request->user();
        if (! $user) {
            return [null, response()->json(['success' => false, 'message' => 'Sesi Anda telah berakhir.'], 401)];
        }

        $businessId = $request->header('X-Business-Id');
        if (! $businessId) {
            return [null, response()->json(['success' => false, 'message' => 'Header X-Business-Id wajib disertakan.'], 400)];
        }

        $business = Business::find($businessId);
        if (! $business) {
            return [null, response()->json(['success' => false, 'message' => 'Usaha tidak ditemukan.'], 404)];
        }

        if (! $user->is_super_admin) {
            $hasMembership = BusinessUser::where('business_id', $business->id)
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->exists();

            if (! $hasMembership) {
                return [null, response()->json(['success' => false, 'message' => 'Anda tidak memiliki akses ke usaha ini.'], 403)];
            }
        }

        return [$business, null];
    }
}
