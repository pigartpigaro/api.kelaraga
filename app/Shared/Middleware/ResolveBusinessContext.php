<?php

namespace App\Shared\Middleware;

use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Businesses\Models\Business;
use App\Modules\Businesses\Models\BusinessUser;
use App\Modules\Staff\Models\Staff;
use App\Shared\Services\BusinessContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveBusinessContext
{
    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Sesi Anda telah berakhir. Silakan login kembali.'], 401);
        }

        $businessId = $request->header('X-Business-Id');
        if (! $businessId) {
            return response()->json([
                'success' => false,
                'message' => 'Header X-Business-Id wajib disertakan.',
            ], 400);
        }

        $business = Business::find($businessId);
        if (! $business) {
            return response()->json(['success' => false, 'message' => 'Business tidak ditemukan.'], 404);
        }

        // Cek aksesibilitas usaha (aktif + trial/langganan) untuk non-super-admin
        if (! $user->is_super_admin && ! $business->isAccessible()) {
            if ($business->subscription_status === 'expired' || ($business->subscription_status === 'trial' && $business->trial_ends_at?->isPast())) {
                $message = 'Masa trial telah berakhir. Silakan hubungi admin untuk mengaktifkan langganan.';
            } elseif (! $business->is_active) {
                $message = 'Usaha Anda sedang dinonaktifkan. Silakan hubungi admin.';
            } else {
                $message = 'Business tidak dapat diakses.';
            }

            return response()->json([
                'success' => false,
                'message' => $message,
                'is_active' => (bool) $business->is_active,
                'subscription_status' => $business->subscription_status,
                'trial_ends_at' => $business->trial_ends_at?->toISOString(),
            ], 403);
        }

        $role = null;
        $staff = null;
        $permissions = [];

        if (! $user->is_super_admin) {
            $membership = BusinessUser::with('role.permissions')
                ->where('business_id', $business->id)
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->first();

            if (! $membership) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak memiliki akses ke business ini.',
                ], 403);
            }

            $role = $membership->role;
            $permissions = $role?->permissions->pluck('slug')->all() ?? [];
            $staff = Staff::where('business_id', $business->id)
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->first();
        }

        $branch = null;
        $requestedBranchId = $request->header('X-Branch-Id');

        if ($staff && $staff->branch_id) {
            if ($requestedBranchId && (int) $requestedBranchId !== (int) $staff->branch_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda hanya memiliki akses ke cabang yang ditugaskan.',
                ], 403);
            }

            $branch = BusinessBranch::where('id', $staff->branch_id)
                ->where('business_id', $business->id)
                ->first();
        } elseif ($requestedBranchId) {
            $branch = BusinessBranch::where('id', $requestedBranchId)
                ->where('business_id', $business->id)
                ->first();

            if (! $branch) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cabang tidak ditemukan pada business ini.',
                ], 404);
            }
        }

        if ($branch && ! $user->is_super_admin && ! $branch->isAccessible()) {
            $message = ($branch->subscription_status === 'expired' || ($branch->subscription_status === 'trial' && $branch->trial_ends_at?->isPast()))
                ? 'Masa trial atau langganan cabang ini telah berakhir. Silakan hubungi admin untuk mengaktifkan langganan cabang.'
                : 'Cabang ini sedang dinonaktifkan. Silakan hubungi admin.';

            return response()->json([
                'success' => false,
                'message' => $message,
                'branch_id' => $branch->id,
                'is_active' => (bool) $branch->is_active,
                'subscription_status' => $branch->subscription_status,
                'trial_ends_at' => $branch->trial_ends_at?->toISOString(),
            ], 403);
        }

        $this->context->set($business, $user, $branch, $role, $staff, $permissions);

        return $next($request);
    }
}
