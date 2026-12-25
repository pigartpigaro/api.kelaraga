<?php

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reports\Services\ReportService;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ReportService $reportService,
        private readonly BusinessContext $context
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['branch_id', 'sport_id', 'service_id', 'date_from', 'date_to', 'status']);
        if ($this->context->branchId()) {
            $filters['branch_id'] = $this->context->branchId();
        }

        $report = $this->reportService->generate($this->context->businessId(), $filters);

        return $this->success($report);
    }
}
