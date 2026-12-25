<?php

namespace App\Modules\Dashboard\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Bookings\Models\Booking;
use App\Modules\CheckIns\Models\CheckIn;
use App\Modules\Memberships\Models\Membership;
use App\Modules\Resources\Models\Resource;
use App\Modules\ServiceUsages\Models\ServiceUsage;
use App\Modules\Transactions\Models\Transaction;
use App\Shared\Services\BusinessContext;
use App\Shared\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $businessId = $this->context->businessId();
        $branchId = $this->context->branchId() ?? $request->integer('branch_id');
        $today = today();

        $checkInQuery = CheckIn::where('business_id', $businessId)->whereDate('checked_in_at', $today);
        $bookingQuery = Booking::where('business_id', $businessId)->whereDate('scheduled_date', $today);
        $trxQuery = Transaction::where('business_id', $businessId)->whereIn('status', ['paid', 'partial']);
        $usageQuery = ServiceUsage::where('business_id', $businessId)->whereDate('used_at', $today);
        $resourceQuery = Resource::where('business_id', $businessId);

        if ($branchId) {
            $checkInQuery->where('branch_id', $branchId);
            $bookingQuery->where('branch_id', $branchId);
            $trxQuery->where('branch_id', $branchId);
            $usageQuery->where('branch_id', $branchId);
            $resourceQuery->where('branch_id', $branchId);
        }

        $todayRevenue = (clone $trxQuery)->whereDate('created_at', $today)->sum('paid_amount');
        $monthRevenue = (clone $trxQuery)->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->sum('paid_amount');

        $revenueChart = (clone $trxQuery)
            ->where('created_at', '>=', now()->subDays(6)->startOfDay())
            ->select(DB::raw('DATE(created_at) as date'), DB::raw('SUM(paid_amount) as total'))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $sportUsageStats = ServiceUsage::where('business_id', $businessId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('used_at', '>=', now()->subDays(30))
            ->select('sport_id', 'sport_name', DB::raw('COUNT(*) as total_usages'))
            ->groupBy('sport_id', 'sport_name')
            ->orderByDesc('total_usages')
            ->get();

        $popularPackages = Membership::query()
            ->join('packages', 'packages.id', '=', 'memberships.package_id')
            ->where('memberships.business_id', $businessId)
            ->where('memberships.status', 'active')
            ->when($branchId, fn ($q) => $q->where('packages.branch_id', $branchId))
            ->select(
                'packages.id as package_id',
                'packages.name as package_name',
                'packages.package_type',
                DB::raw('COUNT(DISTINCT memberships.customer_id) as customer_count'),
                DB::raw('COUNT(memberships.id) as membership_count')
            )
            ->groupBy('packages.id', 'packages.name', 'packages.package_type')
            ->orderByDesc('customer_count')
            ->limit(8)
            ->get();

        return $this->success([
            'summary' => [
                'today_visitors' => $checkInQuery->count(),
                'today_bookings' => $bookingQuery->count(),
                'today_transactions' => (clone $trxQuery)->whereDate('created_at', $today)->count(),
                'today_revenue' => (float) $todayRevenue,
                'month_revenue' => (float) $monthRevenue,
                'active_memberships' => Membership::where('business_id', $businessId)
                    ->where('status', 'active')
                    ->when($branchId, fn ($q) => $q->whereHas('package', fn ($pq) => $pq->where('branch_id', $branchId)))
                    ->count(),
                'today_service_usages' => $usageQuery->count(),
            ],
            'resources' => $resourceQuery->select('id', 'name', 'resource_type', 'status')->get(),
            'revenue_chart' => $revenueChart,
            'sport_usage_stats' => $sportUsageStats,
            'popular_packages' => $popularPackages,
        ]);
    }
}
