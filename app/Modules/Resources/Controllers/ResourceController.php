<?php

namespace App\Modules\Resources\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Resources\Models\Resource;
use App\Modules\Sports\Models\Sport;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ResourceController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Resource::with(['branch:id,name,code', 'sport:id,name,slug'])
            ->where('business_id', $this->context->businessId());

        if ($branchId = ($this->context->branchId() ?? $request->integer('branch_id'))) {
            $query->where('branch_id', $branchId);
        }
        if ($sportId = $request->integer('sport_id')) {
            $query->where('sport_id', $sportId);
        }
        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        return $this->success($query->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'sport_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:255'],
            'resource_type' => ['required', 'in:court,studio,gym_area,pool,room,other'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'status' => ['in:available,maintenance,inactive'],
            'description' => ['nullable', 'string'],
        ]);

        if ($this->context->branchId() && (int) $validated['branch_id'] !== $this->context->branchId()) {
            return $this->error('Tidak berwenang menambah fasilitas di cabang lain.', 403);
        }

        BusinessBranch::where('business_id', $this->context->businessId())->findOrFail($validated['branch_id']);
        Sport::where('business_id', $this->context->businessId())->findOrFail($validated['sport_id']);

        $resource = Resource::create([
            ...$validated,
            'capacity' => $validated['capacity'] ?? 1,
            'business_id' => $this->context->businessId(),
        ]);

        return $this->created($resource->load(['branch:id,name,code', 'sport:id,name,slug']), 'Fasilitas berhasil ditambahkan.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $query = Resource::where('business_id', $this->context->businessId())->where('id', $id);
        if ($branchId = $this->context->branchId()) {
            $query->where('branch_id', $branchId);
        }
        $resource = $query->firstOrFail();

        $validated = $request->validate([
            'sport_id' => ['sometimes', 'nullable', 'integer'],
            'name' => ['sometimes', 'string', 'max:255'],
            'resource_type' => ['sometimes', 'in:court,studio,gym_area,pool,room,other'],
            'capacity' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'in:available,maintenance,inactive'],
            'description' => ['nullable', 'string'],
        ]);

        if (! empty($validated['sport_id'])) {
            Sport::where('business_id', $this->context->businessId())->findOrFail($validated['sport_id']);
        }

        $resource->update($validated);

        return $this->success($resource->fresh(['branch:id,name,code', 'sport:id,name,slug']), 'Fasilitas berhasil diperbarui.');
    }

    public function destroy(int $id): JsonResponse
    {
        $query = Resource::where('business_id', $this->context->businessId())->where('id', $id);
        if ($branchId = $this->context->branchId()) {
            $query->where('branch_id', $branchId);
        }
        $resource = $query->firstOrFail();
        $resource->delete();

        return $this->success(null, 'Fasilitas berhasil dihapus.');
    }
}
