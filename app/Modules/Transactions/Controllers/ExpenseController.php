<?php

namespace App\Modules\Transactions\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Transactions\Models\Expense;
use App\Shared\Services\ActivityLogger;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpenseController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Expense::with(['branch:id,name', 'recorder:id,name'])
            ->where('business_id', $this->context->businessId());

        if ($branchId = ($this->context->branchId() ?? $request->integer('branch_id'))) {
            $query->where('branch_id', $branchId);
        }

        if ($category = $request->string('category')->toString()) {
            $query->where('category', $category);
        }

        return $this->success($query->orderByDesc('expense_date')->orderByDesc('id')->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'category' => ['required', 'in:operational,utilities,salary,maintenance,supplies,other'],
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:1'],
            'expense_date' => ['required', 'date'],
            'payment_method' => ['required', 'in:cash,transfer,qris,card,other'],
            'notes' => ['nullable', 'string'],
        ]);

        $branchId = $this->context->branchId() ?? ($validated['branch_id'] ?? null);
        if (! $branchId) {
            return $this->error('Cabang wajib dipilih.', 422);
        }

        $expense = Expense::create([
            ...$validated,
            'business_id' => $this->context->businessId(),
            'branch_id' => (int) $branchId,
            'recorded_by' => $request->user()->id,
        ]);

        ActivityLogger::log(
            action: 'expense.created',
            businessId: $this->context->businessId(),
            branchId: (int) $branchId,
            userId: $request->user()->id,
            subjectType: Expense::class,
            subjectId: $expense->id,
            properties: ['amount' => $expense->amount, 'title' => $expense->title]
        );

        return $this->created($expense->load(['branch:id,name', 'recorder:id,name']), 'Pengeluaran berhasil dicatat.');
    }

    public function destroy(int $id): JsonResponse
    {
        $query = Expense::where('business_id', $this->context->businessId())->where('id', $id);
        if ($branchId = $this->context->branchId()) {
            $query->where('branch_id', $branchId);
        }
        $query->firstOrFail()->delete();

        return $this->success(null, 'Pengeluaran berhasil dihapus.');
    }
}
