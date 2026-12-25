<?php

namespace App\Modules\Services\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Resources\Models\Resource;
use App\Modules\Services\Models\Service;
use App\Modules\Sports\Models\Sport;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Service::with(['branch:id,name,code', 'sport:id,name,slug,icon,color', 'resources:id,name,branch_id,resource_type'])
            ->where('business_id', $this->context->businessId());

        if ($branchId = ($this->context->branchId() ?? $request->integer('branch_id'))) {
            $query->where('branch_id', $branchId);
        }
        if ($sportId = $request->integer('sport_id')) {
            $query->where('sport_id', $sportId);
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
            'code' => ['nullable', 'string', 'max:50'],
            'service_type' => ['required', 'in:regular,court_rental,class,personal_training,facility_rental'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'duration_minutes' => ['required', 'integer', 'min:1'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'requires_resource' => ['boolean'],
            'requires_booking' => ['boolean'],
            'config' => ['nullable', 'array'],
            'is_active' => ['boolean'],
            'resource_ids' => ['nullable', 'array'],
            'resource_ids.*' => ['integer'],
        ]);

        $branchId = $this->context->branchId() ?? ($validated['branch_id'] ?? null);
        if (! $branchId) {
            return $this->error('Cabang wajib dipilih untuk layanan.', 422);
        }
        BusinessBranch::where('business_id', $this->context->businessId())->findOrFail($branchId);
        Sport::where('business_id', $this->context->businessId())->findOrFail($validated['sport_id']);

        $service = Service::create([
            ...collect($validated)->except('resource_ids')->all(),
            'business_id' => $this->context->businessId(),
            'branch_id' => (int) $branchId,
        ]);

        if (! empty($validated['resource_ids'])) {
            $validIds = Resource::where('business_id', $this->context->businessId())
                ->where('branch_id', $branchId)
                ->whereIn('id', $validated['resource_ids'])
                ->pluck('id')
                ->all();
            $service->resources()->sync($validIds);
        }

        return $this->created($service->load(['branch:id,name,code', 'sport', 'resources']), 'Layanan berhasil ditambahkan.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $query = Service::where('business_id', $this->context->businessId())->where('id', $id);
        if ($branchId = $this->context->branchId()) {
            $query->where('branch_id', $branchId);
        }
        $service = $query->firstOrFail();

        $validated = $request->validate([
            'branch_id' => ['sometimes', 'integer'],
            'sport_id' => ['sometimes', 'integer'],
            'name' => ['sometimes', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'service_type' => ['sometimes', 'in:regular,court_rental,class,personal_training,facility_rental'],
            'description' => ['nullable', 'string'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'duration_minutes' => ['sometimes', 'integer', 'min:1'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'requires_resource' => ['boolean'],
            'requires_booking' => ['boolean'],
            'config' => ['nullable', 'array'],
            'is_active' => ['boolean'],
            'resource_ids' => ['nullable', 'array'],
            'resource_ids.*' => ['integer'],
        ]);

        if (isset($validated['branch_id']) && ! $this->context->branchId()) {
            BusinessBranch::where('business_id', $this->context->businessId())->findOrFail($validated['branch_id']);
        } else {
            unset($validated['branch_id']);
        }

        if (isset($validated['sport_id'])) {
            Sport::where('business_id', $this->context->businessId())->findOrFail($validated['sport_id']);
        }

        $service->update(collect($validated)->except('resource_ids')->all());

        if (array_key_exists('resource_ids', $validated)) {
            $validIds = Resource::where('business_id', $this->context->businessId())
                ->where('branch_id', $service->branch_id)
                ->whereIn('id', $validated['resource_ids'] ?? [])
                ->pluck('id')
                ->all();
            $service->resources()->sync($validIds);
        }

        return $this->success($service->fresh(['branch:id,name,code', 'sport', 'resources']), 'Layanan berhasil diperbarui.');
    }

    public function destroy(int $id): JsonResponse
    {
        $query = Service::where('business_id', $this->context->businessId())->where('id', $id);
        if ($branchId = $this->context->branchId()) {
            $query->where('branch_id', $branchId);
        }
        $service = $query->firstOrFail();
        $service->delete();

        return $this->success(null, 'Layanan berhasil dihapus.');
    }
}
