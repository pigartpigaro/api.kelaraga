<?php

namespace App\Modules\Memberships\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Memberships\Models\Membership;
use App\Modules\Memberships\Services\MembershipService;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MembershipController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly MembershipService $membershipService,
        private readonly BusinessContext $context
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Membership::with(['customer:id,full_name,phone', 'package:id,name,package_type,price'])
            ->where('business_id', $this->context->businessId());

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }
        if ($customerId = $request->integer('customer_id')) {
            $query->where('customer_id', $customerId);
        }

        return $this->success($query->orderByDesc('starts_at')->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer'],
            'package_id' => ['required', 'integer'],
        ]);

        $membership = $this->membershipService->enroll($validated['customer_id'], $validated['package_id']);

        return $this->created($membership, 'Membership berhasil diaktifkan.');
    }

    public function show(int $id): JsonResponse
    {
        $membership = Membership::with(['customer', 'package', 'usages.service:id,name'])
            ->where('business_id', $this->context->businessId())
            ->findOrFail($id);

        return $this->success($membership);
    }

    public function useSession(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'service_id' => ['required', 'integer'],
            'sessions_used' => ['integer', 'min:1'],
            'notes' => ['nullable', 'string'],
        ]);

        $membership = Membership::where('business_id', $this->context->businessId())->findOrFail($id);
        $usage = $this->membershipService->consumeSession(
            membership: $membership,
            serviceId: $validated['service_id'],
            sessions: $validated['sessions_used'] ?? 1,
            notes: $validated['notes'] ?? null
        );

        return $this->created($usage->load('service:id,name'), 'Penggunaan sesi membership berhasil dicatat.');
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $isOwnerOrSa = $user->is_super_admin || $this->context->role()?->slug === 'business_owner';
        if (! $isOwnerOrSa) {
            return $this->error('Hanya Owner atau Super Admin yang dapat mengubah status paket pelanggan.', 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:active,cancelled'],
        ]);

        $membership = Membership::where('business_id', $this->context->businessId())->findOrFail($id);

        if ($validated['status'] === 'active') {
            if ($membership->ends_at && $membership->ends_at->isPast()) {
                return $this->error('Paket sudah melewati masa berlaku dan tidak dapat diaktifkan kembali.', 422);
            }
            if ($membership->remaining_sessions !== null && $membership->remaining_sessions <= 0) {
                return $this->error('Sisa sesi paket sudah habis dan tidak dapat diaktifkan kembali.', 422);
            }
        }

        $membership->update(['status' => $validated['status']]);

        return $this->success(
            $membership->fresh(['customer:id,full_name,phone', 'package:id,name,package_type,price']),
            $validated['status'] === 'active' ? 'Paket pelanggan diaktifkan.' : 'Paket pelanggan dinonaktifkan.'
        );
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if (! $request->user()?->is_super_admin) {
            return $this->error('Hanya Super Admin yang dapat menghapus paket pelanggan.', 403);
        }

        $membership = Membership::where('business_id', $this->context->businessId())->findOrFail($id);
        $membership->delete();

        return $this->success(null, 'Paket pelanggan berhasil dihapus.');
    }
}
