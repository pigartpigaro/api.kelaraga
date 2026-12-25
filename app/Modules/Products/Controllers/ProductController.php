<?php

namespace App\Modules\Products\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Products\Models\Product;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Product::with('branch:id,name')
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
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'in:food,beverage,merchandise,other'],
            'sku' => ['nullable', 'string', 'max:60'],
            'price' => ['required', 'numeric', 'min:0'],
            'stock' => ['integer', 'min:0'],
            'track_stock' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $branchId = $this->context->branchId() ?? ($validated['branch_id'] ?? null);
        if (! $branchId) {
            return $this->error('Cabang wajib dipilih.', 422);
        }

        $product = Product::create([
            ...$validated,
            'business_id' => $this->context->businessId(),
            'branch_id' => (int) $branchId,
        ]);

        return $this->created($product->load('branch:id,name'), 'Produk berhasil ditambahkan.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $product = Product::where('business_id', $this->context->businessId())->findOrFail($id);

        $validated = $request->validate([
            'branch_id' => ['sometimes', 'integer'],
            'name' => ['sometimes', 'string', 'max:255'],
            'category' => ['sometimes', 'in:food,beverage,merchandise,other'],
            'sku' => ['nullable', 'string', 'max:60'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'stock' => ['sometimes', 'integer', 'min:0'],
            'track_stock' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $product->update($validated);

        return $this->success($product->fresh('branch:id,name'), 'Produk berhasil diperbarui.');
    }

    public function destroy(int $id): JsonResponse
    {
        $product = Product::where('business_id', $this->context->businessId())->findOrFail($id);
        $product->delete();

        return $this->success(null, 'Produk berhasil dihapus.');
    }
}
