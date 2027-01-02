<?php

namespace App\Shared\Services;

use App\Models\User;
use App\Modules\Businesses\Models\Business;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class UdevBillingService
{
    public function buildExternalCustomerId(Business $business): string
    {
        $appCode = trim((string) config('services.udev.app_code', 'APP0005'));
        $prefix = $appCode !== '' ? $appCode : 'APP0005';

        return sprintf('%s-%d', $prefix, $business->id);
    }

    /**
     * Ambil status sinkronisasi UDEV yang tersimpan pada operational_settings business.
     *
     * @return array{synced: bool, status: string, external_customer_id: string, udev_customer_id: int|null, synced_at: string|null, last_attempt_at: string|null, last_error: string|null}
     */
    public function getSyncStatus(Business $business): array
    {
        $stored = $business->operational_settings['udev'] ?? [];

        return [
            'synced' => (bool) ($stored['synced'] ?? false),
            'status' => (string) ($stored['status'] ?? 'not_synced'),
            'external_customer_id' => (string) ($stored['external_customer_id'] ?? $this->buildExternalCustomerId($business)),
            'udev_customer_id' => isset($stored['udev_customer_id']) ? (int) $stored['udev_customer_id'] : null,
            'synced_at' => $stored['synced_at'] ?? null,
            'last_attempt_at' => $stored['last_attempt_at'] ?? null,
            'last_error' => $stored['last_error'] ?? null,
        ];
    }

    /**
     * Sinkronisasi tenant ke UDEV Billing (POST /api/v1/integrations/customers).
     * Non-blocking: kegagalan UDEV dicatat ke log & status lokal tanpa menggagalkan registrasi.
     *
     * @return array{synced: bool, status: string, http_status: int|null, external_customer_id: string, message: string}
     */
    public function syncTenant(Business $business, ?User $owner = null): array
    {
        $externalCustomerId = $this->buildExternalCustomerId($business);
        $baseUrl = rtrim((string) config('services.udev.base_url', ''), '/');
        $token = (string) config('services.udev.token', '');
        $resolvedOwner = $owner ?? $this->resolveOwner($business);

        if ($baseUrl === '' || $token === '') {
            $message = 'Konfigurasi UDEV_BASE_URL atau UDEV_CUSTOMERS_TOKEN belum diisi.';
            $this->persistSyncStatus($business, [
                'synced' => false,
                'status' => 'skipped_missing_config',
                'external_customer_id' => $externalCustomerId,
                'last_attempt_at' => now()->toISOString(),
                'last_error' => $message,
            ]);

            Log::warning('UDEV tenant sync dilewati: konfigurasi UDEV_BASE_URL atau UDEV_CUSTOMERS_TOKEN kosong.', [
                'business_id' => $business->id,
                'external_customer_id' => $externalCustomerId,
            ]);

            return [
                'synced' => false,
                'status' => 'skipped_missing_config',
                'http_status' => null,
                'external_customer_id' => $externalCustomerId,
                'message' => $message,
            ];
        }

        $payload = [
            'external_customer_id' => $externalCustomerId,
            'name' => $business->name,
            'owner_name' => $resolvedOwner?->name ?? $business->name,
            'email' => $business->email ?: $resolvedOwner?->email,
            'phone' => $business->phone ?: $resolvedOwner?->phone,
            'status' => $business->is_active ? 'active' : 'inactive',
        ];

        try {
            $response = $this->client($baseUrl, $token)
                ->post('/api/v1/integrations/customers', $payload);

            if ($response->successful()) {
                $nowIso = now()->toISOString();
                $this->persistSyncStatus($business, [
                    'synced' => true,
                    'status' => 'synced',
                    'external_customer_id' => $externalCustomerId,
                    'udev_customer_id' => $response->json('data.id'),
                    'synced_at' => $nowIso,
                    'last_attempt_at' => $nowIso,
                    'last_error' => null,
                ]);

                Log::info('UDEV tenant sync berhasil.', [
                    'business_id' => $business->id,
                    'external_customer_id' => $externalCustomerId,
                    'http_status' => $response->status(),
                ]);

                return [
                    'synced' => true,
                    'status' => 'synced',
                    'http_status' => $response->status(),
                    'external_customer_id' => $externalCustomerId,
                    'message' => 'Usaha berhasil disinkronkan ke UDEV.',
                ];
            }

            $errorMessage = (string) ($response->json('message') ?: 'Sinkronisasi ke UDEV ditolak (HTTP ' . $response->status() . ').');
            $this->persistSyncStatus($business, [
                'synced' => false,
                'status' => 'failed',
                'external_customer_id' => $externalCustomerId,
                'last_attempt_at' => now()->toISOString(),
                'last_error' => $errorMessage,
            ]);

            Log::warning('UDEV tenant sync ditolak oleh server UDEV.', [
                'business_id' => $business->id,
                'external_customer_id' => $externalCustomerId,
                'http_status' => $response->status(),
                'error_code' => $response->json('error_code'),
                'message' => $errorMessage,
            ]);

            return [
                'synced' => false,
                'status' => 'failed',
                'http_status' => $response->status(),
                'external_customer_id' => $externalCustomerId,
                'message' => $errorMessage,
            ];
        } catch (Throwable $e) {
            $errorMessage = 'Gagal terhubung ke server UDEV.';
            $this->persistSyncStatus($business, [
                'synced' => false,
                'status' => 'error',
                'external_customer_id' => $externalCustomerId,
                'last_attempt_at' => now()->toISOString(),
                'last_error' => $errorMessage,
            ]);

            Log::error('UDEV tenant sync gagal terhubung ke server UDEV.', [
                'business_id' => $business->id,
                'external_customer_id' => $externalCustomerId,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return [
                'synced' => false,
                'status' => 'error',
                'http_status' => null,
                'external_customer_id' => $externalCustomerId,
                'message' => $errorMessage,
            ];
        }
    }

    private function resolveOwner(Business $business): ?User
    {
        $memberships = $business->businessUsers()
            ->with(['user', 'role'])
            ->where('is_active', true)
            ->get();

        $ownerMembership = $memberships->first(fn ($bu) => $bu->role?->slug === 'business_owner')
            ?? $memberships->first();

        return $ownerMembership?->user;
    }

    private function persistSyncStatus(Business $business, array $udevData): void
    {
        $settings = is_array($business->operational_settings) ? $business->operational_settings : [];
        $existingUdev = is_array($settings['udev'] ?? null) ? $settings['udev'] : [];
        $settings['udev'] = array_merge($existingUdev, $udevData);

        $business->forceFill(['operational_settings' => $settings])->saveQuietly();
    }

    private function client(string $baseUrl, string $token): PendingRequest
    {
        return Http::baseUrl($baseUrl)
            ->acceptJson()
            ->asJson()
            ->withToken($token)
            ->connectTimeout(3)
            ->timeout(10);
    }

    /**
     * Ambil daftar paket langganan aktif dari UDEV.
     *
     * @return array{ok: bool, data: array<int, array<string, mixed>>, message?: string, http_status?: int|null}
     */
    public function getSubscriptionPlans(): array
    {
        $config = $this->requireConfig();
        if (! $config['ok']) {
            return ['ok' => false, 'data' => [], 'message' => $config['message'], 'http_status' => 422];
        }

        try {
            $response = $this->client($config['base_url'], $config['token'])
                ->get('/api/v1/integrations/subscription-plans', ['per_page' => 100]);

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'data' => [],
                    'message' => (string) ($response->json('message') ?: 'Gagal mengambil paket langganan dari UDEV.'),
                    'http_status' => $response->status(),
                ];
            }

            $plans = array_values(array_filter(
                (array) $response->json('data', []),
                fn ($p) => is_array($p) && ($p['is_active'] ?? true)
            ));

            return ['ok' => true, 'data' => $plans, 'http_status' => $response->status()];
        } catch (Throwable $e) {
            Log::error('UDEV getSubscriptionPlans error.', ['message' => $e->getMessage()]);

            return ['ok' => false, 'data' => [], 'message' => 'Gagal terhubung ke server UDEV.', 'http_status' => 502];
        }
    }

    /**
     * Pastikan tenant sudah tersinkron ke UDEV sebelum preview/invoice.
     *
     * @return array{ok: bool, external_customer_id: string, message?: string}
     */
    public function ensureTenantSynced(Business $business, ?User $owner = null): array
    {
        $status = $this->getSyncStatus($business);
        if ($status['synced']) {
            return ['ok' => true, 'external_customer_id' => $status['external_customer_id']];
        }

        $result = $this->syncTenant($business, $owner);
        if (! $result['synced']) {
            return [
                'ok' => false,
                'external_customer_id' => $result['external_customer_id'],
                'message' => $result['message'],
            ];
        }

        return ['ok' => true, 'external_customer_id' => $result['external_customer_id']];
    }

    /**
     * Simulasi harga, durasi, dan gateway aktif untuk paket tertentu.
     */
    public function previewInvoice(Business $business, string $planCode, int $periodCount = 1, ?User $owner = null): array
    {
        $config = $this->requireConfig();
        if (! $config['ok']) {
            return ['ok' => false, 'message' => $config['message'], 'http_status' => 422];
        }

        $sync = $this->ensureTenantSynced($business, $owner);
        if (! $sync['ok']) {
            return ['ok' => false, 'message' => $sync['message'] ?? 'Usaha gagal disinkronkan ke UDEV.', 'http_status' => 422];
        }

        try {
            $response = $this->client($config['base_url'], $config['token'])
                ->post("/api/v1/integrations/customers/{$sync['external_customer_id']}/invoice-preview", [
                    'subscription_plan_code' => $planCode,
                    'period_count' => $periodCount,
                ]);

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'message' => (string) ($response->json('message') ?: 'Gagal menghitung preview tagihan UDEV.'),
                    'http_status' => $response->status(),
                ];
            }

            return ['ok' => true, 'data' => $response->json('data'), 'http_status' => $response->status()];
        } catch (Throwable $e) {
            Log::error('UDEV previewInvoice error.', ['business_id' => $business->id, 'message' => $e->getMessage()]);

            return ['ok' => false, 'message' => 'Gagal terhubung ke server UDEV.', 'http_status' => 502];
        }
    }

    /**
     * Terbitkan invoice baru di UDEV.
     */
    public function createInvoice(Business $business, string $planCode, int $periodCount = 1, ?User $owner = null): array
    {
        $config = $this->requireConfig();
        if (! $config['ok']) {
            return ['ok' => false, 'message' => $config['message'], 'http_status' => 422];
        }

        $sync = $this->ensureTenantSynced($business, $owner);
        if (! $sync['ok']) {
            return ['ok' => false, 'message' => $sync['message'] ?? 'Usaha gagal disinkronkan ke UDEV.', 'http_status' => 422];
        }

        $idempotencyKey = sprintf('inv-b%d-%s', $business->id, Str::lower(Str::random(16)));

        try {
            $response = $this->client($config['base_url'], $config['token'])
                ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                ->post("/api/v1/integrations/customers/{$sync['external_customer_id']}/invoices", [
                    'subscription_plan_code' => $planCode,
                    'period_count' => $periodCount,
                    'due_at' => now()->addHours(24)->toIso8601String(),
                    'idempotency_key' => $idempotencyKey,
                ]);

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'message' => (string) ($response->json('message') ?: 'Gagal membuat invoice di UDEV.'),
                    'http_status' => $response->status(),
                ];
            }

            return ['ok' => true, 'data' => $response->json('data'), 'http_status' => $response->status()];
        } catch (Throwable $e) {
            Log::error('UDEV createInvoice error.', ['business_id' => $business->id, 'message' => $e->getMessage()]);

            return ['ok' => false, 'message' => 'Gagal terhubung ke server UDEV.', 'http_status' => 502];
        }
    }

    /**
     * Inisiasi checkout pembayaran (Midtrans / DANA) untuk sebuah invoice UDEV.
     */
    public function checkoutInvoice(
        Business $business,
        string $invoiceNumber,
        ?string $provider = null,
        ?string $paymentMethod = null,
        ?string $bank = null,
    ): array {
        $config = $this->requireConfig();
        if (! $config['ok']) {
            return ['ok' => false, 'message' => $config['message'], 'http_status' => 422];
        }

        $effectiveBank = $bank ?: (is_string($paymentMethod) && str_starts_with($paymentMethod, 'va_') ? substr($paymentMethod, 3) : null);
        $idempotencyKey = sprintf('chk-b%d-%s', $business->id, Str::lower(Str::random(16)));
        $payload = array_filter([
            'provider' => $provider,
            'payment_method' => $paymentMethod,
            'bank' => $effectiveBank,
            'idempotency_key' => $idempotencyKey,
        ], fn ($v) => $v !== null && $v !== '');

        try {
            $response = $this->client($config['base_url'], $config['token'])
                ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                ->post("/api/v1/integrations/invoices/{$invoiceNumber}/checkout", $payload);

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'message' => $this->extractErrorMessage($response, 'Gagal memulai pembayaran di UDEV.'),
                    'http_status' => $response->status(),
                ];
            }

            return ['ok' => true, 'data' => $response->json('data'), 'http_status' => $response->status()];
        } catch (Throwable $e) {
            Log::error('UDEV checkoutInvoice error.', [
                'business_id' => $business->id,
                'invoice_number' => $invoiceNumber,
                'message' => $e->getMessage(),
            ]);

            return ['ok' => false, 'message' => 'Gagal terhubung ke server UDEV.', 'http_status' => 502];
        }
    }

    /**
     * Cek status invoice di UDEV. Jika status=paid, tambahkan masa aktif secara idempoten.
     */
    public function getInvoiceAndReconcile(Business $business, string $invoiceNumber): array
    {
        $config = $this->requireConfig();
        if (! $config['ok']) {
            return ['ok' => false, 'message' => $config['message'], 'http_status' => 422];
        }

        try {
            $response = $this->client($config['base_url'], $config['token'])
                ->get("/api/v1/integrations/invoices/{$invoiceNumber}");

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'message' => (string) ($response->json('message') ?: 'Gagal mengambil status invoice dari UDEV.'),
                    'http_status' => $response->status(),
                ];
            }

            $invoice = (array) $response->json('data', []);
            $applied = false;
            if (($invoice['status'] ?? null) === 'paid') {
                $applied = $this->applyPaidInvoiceIdempotently($business, $invoice);
            }

            return [
                'ok' => true,
                'data' => $invoice,
                'applied' => $applied,
                'http_status' => $response->status(),
            ];
        } catch (Throwable $e) {
            Log::error('UDEV getInvoice error.', [
                'business_id' => $business->id,
                'invoice_number' => $invoiceNumber,
                'message' => $e->getMessage(),
            ]);

            return ['ok' => false, 'message' => 'Gagal terhubung ke server UDEV.', 'http_status' => 502];
        }
    }

    /**
     * Ambil riwayat transaksi/invoice usaha dari UDEV dan rekonsiliasi invoice paid yang belum diterapkan.
     */
    public function getTransactionsAndReconcile(Business $business): array
    {
        $config = $this->requireConfig();
        if (! $config['ok']) {
            return ['ok' => true, 'data' => [], 'http_status' => 200];
        }

        $syncStatus = $this->getSyncStatus($business);
        if (! $syncStatus['synced']) {
            return ['ok' => true, 'data' => [], 'http_status' => 200];
        }

        try {
            $response = $this->client($config['base_url'], $config['token'])
                ->get("/api/v1/integrations/customers/{$syncStatus['external_customer_id']}/transactions", [
                    'per_page' => 20,
                ]);

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'data' => [],
                    'message' => (string) ($response->json('message') ?: 'Gagal mengambil riwayat tagihan UDEV.'),
                    'http_status' => $response->status(),
                ];
            }

            $items = (array) $response->json('data', []);
            foreach ($items as $item) {
                if (is_array($item) && ($item['status'] ?? null) === 'paid' && ! empty($item['invoice_number'])) {
                    $this->applyPaidInvoiceIdempotently($business, $item);
                }
            }

            return ['ok' => true, 'data' => $items, 'http_status' => $response->status()];
        } catch (Throwable $e) {
            Log::error('UDEV getTransactions error.', ['business_id' => $business->id, 'message' => $e->getMessage()]);

            return ['ok' => false, 'data' => [], 'message' => 'Gagal terhubung ke server UDEV.', 'http_status' => 502];
        }
    }

    /**
     * Terapkan penambahan masa aktif secara idempoten (jika ada sisa masa aktif, ditambahkan dari tanggal berakhir yang ada).
     */
    public function applyPaidInvoiceIdempotently(Business $business, array $invoice): bool
    {
        $invoiceNumber = (string) ($invoice['invoice_number'] ?? '');
        if ($invoiceNumber === '') {
            return false;
        }

        $durationDays = (int) ($invoice['plan']['duration_days'] ?? 0);
        if ($durationDays <= 0) {
            $periodCount = max(1, (int) ($invoice['period_count'] ?? 1));
            $durationDays = 30 * $periodCount;
        }

        return DB::transaction(function () use ($business, $invoiceNumber, $durationDays): bool {
            $locked = Business::with('branches')->lockForUpdate()->find($business->id);
            if (! $locked) {
                return false;
            }

            $settings = is_array($locked->operational_settings) ? $locked->operational_settings : [];
            $settled = is_array($settings['udev_settled_invoices'] ?? null) ? $settings['udev_settled_invoices'] : [];

            if (array_key_exists($invoiceNumber, $settled)) {
                return false;
            }

            $previousExpiresAt = $locked->trial_ends_at?->copy();
            $baseDate = ($previousExpiresAt && $previousExpiresAt->isFuture()) ? $previousExpiresAt->copy() : now();
            $newExpiresAt = $baseDate->copy()->addDays($durationDays);

            $settled[$invoiceNumber] = [
                'duration_days' => $durationDays,
                'previous_expires_at' => $previousExpiresAt?->toISOString(),
                'new_expires_at' => $newExpiresAt->toISOString(),
                'applied_at' => now()->toISOString(),
            ];
            $settings['udev_settled_invoices'] = $settled;

            $locked->forceFill([
                'subscription_status' => 'active',
                'is_active' => true,
                'trial_ends_at' => $newExpiresAt,
                'operational_settings' => $settings,
            ])->save();

            foreach ($locked->branches as $branch) {
                $branchPrev = $branch->trial_ends_at?->copy();
                $branchBase = ($branchPrev && $branchPrev->isFuture()) ? $branchPrev->copy() : now();
                $branch->forceFill([
                    'subscription_status' => 'active',
                    'is_active' => true,
                    'trial_ends_at' => $branchBase->addDays($durationDays),
                ])->save();
            }

            Log::info('Masa aktif usaha diperpanjang dari pembayaran UDEV.', [
                'business_id' => $locked->id,
                'invoice_number' => $invoiceNumber,
                'duration_days' => $durationDays,
                'previous_expires_at' => $previousExpiresAt?->toISOString(),
                'new_expires_at' => $newExpiresAt->toISOString(),
            ]);

            return true;
        });
    }

    /**
     * @return array{ok: bool, base_url: string, token: string, message?: string}
     */
    private function requireConfig(): array
    {
        $baseUrl = rtrim((string) config('services.udev.base_url', ''), '/');
        $token = (string) config('services.udev.token', '');

        if ($baseUrl === '' || $token === '') {
            return [
                'ok' => false,
                'base_url' => $baseUrl,
                'token' => $token,
                'message' => 'Konfigurasi UDEV_BASE_URL atau UDEV_CUSTOMERS_TOKEN belum diisi.',
            ];
        }

        return ['ok' => true, 'base_url' => $baseUrl, 'token' => $token];
    }

    private function extractErrorMessage(\Illuminate\Http\Client\Response $response, string $fallback): string
    {
        $errors = $response->json('errors');
        if (is_array($errors)) {
            foreach ($errors as $messages) {
                if (is_array($messages) && ! empty($messages[0]) && is_string($messages[0])) {
                    return $messages[0];
                }
                if (is_string($messages) && $messages !== '') {
                    return $messages;
                }
            }
        }

        $message = $response->json('message');
        return is_string($message) && $message !== '' ? $message : $fallback;
    }
}
