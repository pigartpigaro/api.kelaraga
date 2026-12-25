<?php

namespace App\Modules\Sports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Sports\Models\Sport;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SportController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Sport::with('branch:id,name,code')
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
            'name' => ['required', 'string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:60'],
            'color' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        $branchId = $this->context->branchId() ?? ($validated['branch_id'] ?? null);
        if (! $branchId) {
            return $this->error('Cabang wajib dipilih.', 422);
        }
        BusinessBranch::where('business_id', $this->context->businessId())->findOrFail($branchId);

        $sport = Sport::create([
            ...$validated,
            'business_id' => $this->context->businessId(),
            'branch_id' => (int) $branchId,
            'slug' => Str::slug($validated['name']) . '-' . Str::lower(Str::random(4)),
        ]);

        return $this->created($sport->load('branch:id,name,code'), 'Kategori olahraga berhasil ditambahkan.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $query = Sport::where('business_id', $this->context->businessId())->where('id', $id);
        if ($branchId = $this->context->branchId()) {
            $query->where('branch_id', $branchId);
        }
        $sport = $query->firstOrFail();

        $validated = $request->validate([
            'branch_id' => ['sometimes', 'integer'],
            'name' => ['sometimes', 'string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:60'],
            'color' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        if (isset($validated['branch_id']) && ! $this->context->branchId()) {
            BusinessBranch::where('business_id', $this->context->businessId())->findOrFail($validated['branch_id']);
        } else {
            unset($validated['branch_id']);
        }

        $sport->update($validated);

        return $this->success($sport->fresh('branch:id,name,code'), 'Kategori olahraga berhasil diperbarui.');
    }

    public function destroy(int $id): JsonResponse
    {
        $query = Sport::where('business_id', $this->context->businessId())->where('id', $id);
        if ($branchId = $this->context->branchId()) {
            $query->where('branch_id', $branchId);
        }
        $sport = $query->firstOrFail();

        if ($sport->services()->exists()) {
            return $this->error('Kategori olahraga tidak dapat dihapus karena masih digunakan oleh layanan.', 422);
        }
        $sport->delete();

        return $this->success(null, 'Kategori olahraga berhasil dihapus.');
    }
}
