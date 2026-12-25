<?php

namespace App\Modules\Packages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Packages\Models\Package;
use App\Modules\Packages\Models\PackageItem;
use App\Modules\Services\Models\Service;
use App\Modules\Sports\Models\Sport;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PackageController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Package::with(['branch:id,name,code', 'sport:id,name,slug', 'items.service:id,name,sport_id'])
            ->where('business_id', $this->context->businessId());

        if ($branchId = ($this->context->branchId() ?? $request->integer('branch_id'))) {
            $query->where('branch_id', $branchId);
        }
        if ($request->boolean('active_only')) {
            $query->where('is_active', true);
        }

        return $this->success($query->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'sport_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'package_type' => ['required', 'in:duration,session,quota,combo'],
            'price' => ['required', 'numeric', 'min:0'],
            'validity_days' => ['nullable', 'integer', 'min:1'],
            'total_sessions' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_day' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['boolean'],
            'items' => ['nullable', 'array'],
            'items.*.service_id' => ['required', 'integer'],
            'items.*.session_quota' => ['nullable', 'integer', 'min:1'],
        ]);

        $businessId = $this->context->businessId();
        $branchId = $this->context->branchId() ?? ($validated['branch_id'] ?? null);
        if (! $branchId) {
            return $this->error('Cabang wajib dipilih.', 422);
        }
        BusinessBranch::where('business_id', $businessId)->findOrFail($branchId);
        Sport::where('business_id', $businessId)->findOrFail($validated['sport_id']);

        $package = DB::transaction(function () use ($validated, $businessId, $branchId) {
            $pkg = Package::create([
                ...collect($validated)->except('items')->all(),
                'business_id' => $businessId,
                'branch_id' => (int) $branchId,
            ]);

            foreach ($validated['items'] ?? [] as $item) {
                $svc = Service::where('business_id', $businessId)->findOrFail($item['service_id']);
                PackageItem::create([
                    'package_id' => $pkg->id,
                    'service_id' => $svc->id,
                    'session_quota' => $item['session_quota'] ?? null,
                ]);
            }

            return $pkg->load(['branch:id,name,code', 'sport:id,name,slug', 'items.service:id,name,sport_id']);
        });

        return $this->created($package, 'Paket berhasil ditambahkan.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $businessId = $this->context->businessId();
        $query = Package::where('business_id', $businessId)->where('id', $id);
        if ($branchId = $this->context->branchId()) {
            $query->where('branch_id', $branchId);
        }
        $package = $query->firstOrFail();

        $validated = $request->validate([
            'branch_id' => ['sometimes', 'integer'],
            'sport_id' => ['sometimes', 'integer'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'package_type' => ['sometimes', 'in:duration,session,quota,combo'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'validity_days' => ['nullable', 'integer', 'min:1'],
            'total_sessions' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_day' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['boolean'],
            'items' => ['nullable', 'array'],
            'items.*.service_id' => ['required', 'integer'],
            'items.*.session_quota' => ['nullable', 'integer', 'min:1'],
        ]);

        if (isset($validated['branch_id']) && ! $this->context->branchId()) {
            BusinessBranch::where('business_id', $businessId)->findOrFail($validated['branch_id']);
        } else {
            unset($validated['branch_id']);
        }

        if (isset($validated['sport_id'])) {
            Sport::where('business_id', $businessId)->findOrFail($validated['sport_id']);
        }

        DB::transaction(function () use ($package, $validated, $businessId) {
            $package->update(collect($validated)->except('items')->all());

            if (array_key_exists('items', $validated)) {
                $package->items()->delete();
                foreach ($validated['items'] ?? [] as $item) {
                    $svc = Service::where('business_id', $businessId)->findOrFail($item['service_id']);
                    PackageItem::create([
                        'package_id' => $package->id,
                        'service_id' => $svc->id,
                        'session_quota' => $item['session_quota'] ?? null,
                    ]);
                }
            }
        });

        return $this->success($package->fresh(['branch:id,name,code', 'sport:id,name,slug', 'items.service:id,name,sport_id']), 'Paket berhasil diperbarui.');
    }

    public function destroy(int $id): JsonResponse
    {
        $query = Package::where('business_id', $this->context->businessId())->where('id', $id);
        if ($branchId = $this->context->branchId()) {
            $query->where('branch_id', $branchId);
        }
        $pkg = $query->firstOrFail();
        $pkg->delete();

        return $this->success(null, 'Paket berhasil dihapus.');
    }
}
