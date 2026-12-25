<?php

namespace App\Modules\Reports\Services;

use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingItem;
use App\Modules\CheckIns\Models\CheckIn;
use App\Modules\Memberships\Models\Membership;
use App\Modules\ServiceUsages\Models\ServiceUsage;
use App\Modules\Sports\Models\Sport;
use App\Modules\Transactions\Models\Expense;
use App\Modules\Transactions\Models\Refund;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Transactions\Models\TransactionItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReportService
{
    public function generate(int $businessId, array $filters): array
    {
        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;
        $sportId = (! empty($filters['sport_id']) && $filters['sport_id'] !== 'all') ? (int) $filters['sport_id'] : null;
        $serviceId = ! empty($filters['service_id']) ? (int) $filters['service_id'] : null;
        $status = ! empty($filters['status']) ? (string) $filters['status'] : null;

        $dateFrom = ! empty($filters['date_from'])
            ? Carbon::parse($filters['date_from'])->startOfDay()
            : now()->subDays(29)->startOfDay();
        $dateTo = ! empty($filters['date_to'])
            ? Carbon::parse($filters['date_to'])->endOfDay()
            : now()->endOfDay();

        // 1. Bookings & Booking Items
        $bookingItemsQuery = BookingItem::query()
            ->join('bookings', 'bookings.id', '=', 'booking_items.booking_id')
            ->where('bookings.business_id', $businessId)
            ->whereNull('bookings.deleted_at')
            ->whereBetween('bookings.scheduled_date', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->when($branchId, fn ($q) => $q->where('bookings.branch_id', $branchId))
            ->when($sportId, fn ($q) => $q->where('booking_items.sport_id', $sportId))
            ->when($serviceId, fn ($q) => $q->where('booking_items.service_id', $serviceId))
            ->when($status, fn ($q) => $q->where('bookings.status', $status));

        $totalBookings = (clone $bookingItemsQuery)->distinct('bookings.id')->count('bookings.id');

        $bookingsBySport = (clone $bookingItemsQuery)
            ->select(
                'booking_items.sport_id',
                'booking_items.sport_name',
                DB::raw('COUNT(DISTINCT bookings.id) as total_bookings'),
                DB::raw('SUM(booking_items.subtotal) as booking_value')
            )
            ->groupBy('booking_items.sport_id', 'booking_items.sport_name')
            ->get();

        // 2. Transactions & Revenue (avoiding double counting; using paid/partial transactions)
        $trxStatusFilter = $status ? [$status] : ['paid', 'partial'];
        $trxItemsQuery = TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->where('transactions.business_id', $businessId)
            ->whereNull('transactions.deleted_at')
            ->whereIn('transactions.status', $trxStatusFilter)
            ->whereBetween('transactions.created_at', [$dateFrom, $dateTo])
            ->when($branchId, fn ($q) => $q->where('transactions.branch_id', $branchId))
            ->when($sportId, fn ($q) => $q->where('transaction_items.sport_id', $sportId))
            ->when($serviceId, fn ($q) => $q->where('transaction_items.service_id', $serviceId));

        $totalTransactions = (clone $trxItemsQuery)->distinct('transactions.id')->count('transactions.id');
        $grossRevenue = (float) (clone $trxItemsQuery)->sum('transaction_items.subtotal');

        $refundTotal = 0.0;
        if (! $sportId && ! $serviceId) {
            $refundTotal = (float) Refund::query()
                ->join('transactions', 'transactions.id', '=', 'refunds.transaction_id')
                ->where('refunds.business_id', $businessId)
                ->when($branchId, fn ($q) => $q->where('transactions.branch_id', $branchId))
                ->whereBetween('refunds.refunded_at', [$dateFrom, $dateTo])
                ->sum('refunds.amount');
        }

        $revenueBySport = (clone $trxItemsQuery)
            ->select(
                'transaction_items.sport_id',
                DB::raw("COALESCE(transaction_items.sport_name, 'Unassigned Sport') as sport_name"),
                DB::raw('COUNT(DISTINCT transactions.id) as total_transactions'),
                DB::raw('SUM(transaction_items.subtotal) as total_revenue')
            )
            ->groupBy('transaction_items.sport_id', 'transaction_items.sport_name')
            ->get();

        // 3. Service Usages
        $usageQuery = ServiceUsage::where('business_id', $businessId)
            ->whereBetween('used_at', [$dateFrom, $dateTo])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($sportId, fn ($q) => $q->where('sport_id', $sportId))
            ->when($serviceId, fn ($q) => $q->where('service_id', $serviceId));

        $totalServiceUsages = (clone $usageQuery)->count();
        $usagesBySport = (clone $usageQuery)
            ->select('sport_id', 'sport_name', DB::raw('COUNT(*) as total_usages'), DB::raw('SUM(quantity) as total_quantity'))
            ->groupBy('sport_id', 'sport_name')
            ->get();

        // 4. Customer Visits (Check-ins) — Unassigned Sport if not linked to any service_usage
        $checkInBase = CheckIn::where('business_id', $businessId)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('checked_in_at', [$dateFrom, $dateTo])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId));

        if ($sportId) {
            $totalVisits = (clone $checkInBase)
                ->whereIn('id', function ($sub) use ($businessId, $sportId, $serviceId) {
                    $sub->select('check_in_id')
                        ->from('service_usages')
                        ->whereNotNull('check_in_id')
                        ->where('business_id', $businessId)
                        ->where('sport_id', $sportId)
                        ->when($serviceId, fn ($q) => $q->where('service_id', $serviceId));
                })
                ->count();
        } else {
            $totalVisits = (clone $checkInBase)->count();
        }

        $linkedCheckInIds = ServiceUsage::where('business_id', $businessId)
            ->whereNotNull('check_in_id')
            ->pluck('check_in_id');

        $unassignedVisits = (clone $checkInBase)
            ->whereNotIn('id', $linkedCheckInIds)
            ->count();

        // 5. Trends (Daily Bookings & Revenue)
        $bookingTrend = (clone $bookingItemsQuery)
            ->select(
                'bookings.scheduled_date as date',
                DB::raw('COUNT(DISTINCT bookings.id) as total')
            )
            ->groupBy('bookings.scheduled_date')
            ->orderBy('bookings.scheduled_date')
            ->get();

        $revenueTrend = (clone $trxItemsQuery)
            ->select(
                DB::raw('DATE(transactions.created_at) as date'),
                DB::raw('SUM(transaction_items.subtotal) as total')
            )
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // 6. By Service breakdown
        $byService = (clone $trxItemsQuery)
            ->leftJoin('services', 'services.id', '=', 'transaction_items.service_id')
            ->select(
                'transaction_items.service_id',
                'transaction_items.item_name as service_name',
                'transaction_items.sport_id',
                DB::raw("COALESCE(transaction_items.sport_name, 'Unassigned Sport') as sport_name"),
                DB::raw('SUM(transaction_items.quantity) as total_qty'),
                DB::raw('SUM(transaction_items.subtotal) as total_revenue')
            )
            ->groupBy('transaction_items.service_id', 'transaction_items.item_name', 'transaction_items.sport_id', 'transaction_items.sport_name')
            ->orderByDesc('total_revenue')
            ->get();

        // 7. By Branch breakdown
        $byBranch = Transaction::query()
            ->join('business_branches', 'business_branches.id', '=', 'transactions.branch_id')
            ->where('transactions.business_id', $businessId)
            ->whereNull('transactions.deleted_at')
            ->whereIn('transactions.status', $trxStatusFilter)
            ->whereBetween('transactions.created_at', [$dateFrom, $dateTo])
            ->when($branchId, fn ($q) => $q->where('transactions.branch_id', $branchId))
            ->select(
                'business_branches.id as branch_id',
                'business_branches.name as branch_name',
                DB::raw('COUNT(transactions.id) as total_transactions'),
                DB::raw('SUM(transactions.paid_amount) as total_paid')
            )
            ->groupBy('business_branches.id', 'business_branches.name')
            ->get();

        // 8. Memberships & Expenses summary
        $activeMemberships = Membership::where('business_id', $businessId)->where('status', 'active')->count();

        $expenseQuery = Expense::where('business_id', $businessId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('expense_date', [$dateFrom->toDateString(), $dateTo->toDateString()]);

        $totalExpenses = $sportId ? 0.0 : (float) (clone $expenseQuery)->sum('amount');
        $expensesByCategory = $sportId
            ? collect()
            : (clone $expenseQuery)
                ->select('category', DB::raw('COUNT(*) as total_count'), DB::raw('SUM(amount) as total_amount'))
                ->groupBy('category')
                ->get();
        $netRevenue = max(0, $grossRevenue - $refundTotal);

        // Combine Sport Category Table
        $sports = Sport::where('business_id', $businessId)
            ->when($sportId, fn ($q) => $q->where('id', $sportId))
            ->get();

        $sportBreakdown = $sports->map(function ($sport) use ($bookingsBySport, $revenueBySport, $usagesBySport) {
            $b = $bookingsBySport->firstWhere('sport_id', $sport->id);
            $r = $revenueBySport->firstWhere('sport_id', $sport->id);
            $u = $usagesBySport->firstWhere('sport_id', $sport->id);

            return [
                'sport_id' => $sport->id,
                'sport_name' => $sport->name,
                'color' => $sport->color,
                'total_bookings' => (int) ($b->total_bookings ?? 0),
                'total_transactions' => (int) ($r->total_transactions ?? 0),
                'total_revenue' => (float) ($r->total_revenue ?? 0),
                'total_service_usages' => (int) ($u->total_usages ?? 0),
            ];
        })->values();

        return [
            'filters' => [
                'branch_id' => $branchId,
                'sport_id' => $sportId ?? 'all',
                'service_id' => $serviceId,
                'date_from' => $dateFrom->toDateString(),
                'date_to' => $dateTo->toDateString(),
                'status' => $status,
            ],
            'summary' => [
                'total_visits' => $totalVisits,
                'unassigned_sport_visits' => $sportId ? 0 : $unassignedVisits,
                'total_bookings' => $totalBookings,
                'total_transactions' => $totalTransactions,
                'gross_revenue' => $grossRevenue,
                'refund_total' => $refundTotal,
                'net_revenue' => $netRevenue,
                'total_expenses' => $totalExpenses,
                'net_profit' => $netRevenue - $totalExpenses,
                'total_service_usages' => $totalServiceUsages,
                'active_memberships' => $activeMemberships,
            ],
            'by_sport' => $sportBreakdown,
            'by_service' => $byService,
            'by_branch' => $byBranch,
            'by_expense_category' => $expensesByCategory,
            'trends' => [
                'bookings' => $bookingTrend,
                'revenue' => $revenueTrend,
            ],
        ];
    }
}
