<?php

use App\Modules\Auth\Controllers\AuthController;
use App\Modules\Bookings\Controllers\BookingController;
use App\Modules\Branches\Controllers\BranchController;
use App\Modules\Businesses\Controllers\BusinessController;
use App\Modules\Businesses\Controllers\SubscriptionBillingController;
use App\Modules\Businesses\Controllers\SuperAdminBusinessController;
use App\Modules\CheckIns\Controllers\CheckInController;
use App\Modules\CheckIns\Controllers\CustomerQrController;
use App\Modules\Customers\Controllers\CustomerController;
use App\Modules\Customers\Controllers\CustomerPortalController;
use App\Modules\Dashboard\Controllers\DashboardController;
use App\Modules\Memberships\Controllers\MembershipController;
use App\Modules\Packages\Controllers\PackageController;
use App\Modules\Products\Controllers\ProductController;
use App\Modules\Reports\Controllers\ReportController;
use App\Modules\Resources\Controllers\ResourceController;
use App\Modules\Services\Controllers\ServiceController;
use App\Modules\ServiceUsages\Controllers\ServiceUsageController;
use App\Modules\Sports\Controllers\SportController;
use App\Modules\Staff\Controllers\StaffController;
use App\Modules\Transactions\Controllers\ExpenseController;
use App\Modules\Transactions\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

// Public Auth Routes
Route::prefix('auth')->group(function () {
    Route::get('/captcha', [AuthController::class, 'captcha'])->middleware('throttle:40,1');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:15,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1');
});

Route::get('/logos/{filename}', [BusinessController::class, 'serveLogo']);

// Authenticated Global Routes
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Subscription & UDEV Billing (tetap dapat diakses meski usaha expired agar bisa bayar)
    Route::prefix('subscription')->group(function () {
        Route::get('/plans', [SubscriptionBillingController::class, 'plans']);
        Route::post('/preview', [SubscriptionBillingController::class, 'preview']);
        Route::post('/checkout', [SubscriptionBillingController::class, 'checkout']);
        Route::get('/invoices/{invoiceNumber}', [SubscriptionBillingController::class, 'showInvoice'])
            ->where('invoiceNumber', '[A-Za-z0-9-]{1,100}');
        Route::get('/transactions', [SubscriptionBillingController::class, 'transactions']);
    });

    // Super Admin Business Management
    Route::middleware('super.admin')->prefix('super-admin')->group(function () {
        Route::get('/businesses', [SuperAdminBusinessController::class, 'index']);
        Route::get('/businesses/stats', [SuperAdminBusinessController::class, 'getStats']);
        Route::get('/businesses/{businessId}', [SuperAdminBusinessController::class, 'show']);
        Route::put('/businesses/{businessId}', [SuperAdminBusinessController::class, 'update']);
        Route::put('/businesses/{businessId}/subscription', [SuperAdminBusinessController::class, 'updateSubscription']);
        Route::put('/businesses/{businessId}/toggle-active', [SuperAdminBusinessController::class, 'toggleActive']);
        Route::post('/businesses/{businessId}/trial/extend', [SuperAdminBusinessController::class, 'extendTrial']);
        Route::post('/businesses/{businessId}/sync-udev', [SuperAdminBusinessController::class, 'syncUdev']);
        Route::delete('/businesses/{businessId}', [SuperAdminBusinessController::class, 'destroy']);

        // Super Admin Branch Management (cross-business)
        Route::prefix('businesses/{businessId}')->group(function () {
            Route::get('/branches', [BranchController::class, 'indexForSuperAdmin']);
            Route::post('/branches', [BranchController::class, 'storeForSuperAdmin']);
            Route::put('/branches/{branchId}', [BranchController::class, 'updateForSuperAdmin']);
            Route::put('/branches/{branchId}/toggle-active', [SuperAdminBusinessController::class, 'toggleBranchActive']);
            Route::put('/branches/{branchId}/subscription', [SuperAdminBusinessController::class, 'updateBranchSubscription']);
            Route::post('/branches/{branchId}/trial/extend', [SuperAdminBusinessController::class, 'extendBranchTrial']);
            Route::delete('/branches/{branchId}', [BranchController::class, 'destroyForSuperAdmin']);
            Route::post('/branches/{branchId}/qr/rotate', [BranchController::class, 'rotateQrForSuperAdmin']);

            // Super Admin Staff Management (cross-business)
        Route::get('/staff', [StaffController::class, 'indexForSuperAdmin']);
        Route::post('/staff', [StaffController::class, 'storeForSuperAdmin']);
        Route::put('/staff/{staffId}', [StaffController::class, 'updateForSuperAdmin']);
        Route::delete('/staff/{staffId}', [StaffController::class, 'destroyForSuperAdmin']);

        // Super Admin Customer Management (cross-business)
        Route::get('/customers', [CustomerController::class, 'indexForSuperAdmin']);
        Route::post('/customers', [CustomerController::class, 'storeForSuperAdmin']);
        Route::get('/customers/{customerId}', [CustomerController::class, 'showForSuperAdmin']);
        Route::put('/customers/{customerId}/status', [CustomerController::class, 'updateStatusForSuperAdmin']);
        Route::delete('/customers/{customerId}', [CustomerController::class, 'destroyForSuperAdmin']);
        });
    });

    // Customer PWA App Routes (cross-business global identity)
    Route::prefix('customer')->group(function () {
        Route::get('/qr', [CustomerQrController::class, 'myQr']);
        Route::post('/qr/regenerate', [CustomerQrController::class, 'regenerateQr']);
        Route::post('/check-in/scan-branch', [CustomerQrController::class, 'scanBranch'])->middleware('throttle:30,1');
        Route::get('/check-ins', [CustomerQrController::class, 'history']);

        Route::get('/businesses', [CustomerPortalController::class, 'businesses']);
        Route::get('/businesses/{businessId}/catalog', [CustomerPortalController::class, 'businessCatalog']);
        Route::post('/bookings', [CustomerPortalController::class, 'createBooking']);
        Route::get('/bookings', [CustomerPortalController::class, 'bookings']);
        Route::get('/memberships', [CustomerPortalController::class, 'memberships']);
        Route::get('/service-usages', [CustomerPortalController::class, 'serviceUsages']);
        Route::get('/transactions', [CustomerPortalController::class, 'transactions']);
        Route::get('/notifications', [CustomerPortalController::class, 'notifications']);
    });

    // Multi-Tenant Business Operational Routes (requires X-Business-Id)
    Route::middleware('business.context')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('permission:dashboard.view');

        // Business & Branches
        Route::get('/business', [BusinessController::class, 'show']);
        Route::put('/business', [BusinessController::class, 'update'])->middleware('permission:business.manage');
        Route::post('/business/logo', [BusinessController::class, 'uploadLogo'])->middleware('permission:business.manage');
        Route::delete('/business/logo', [BusinessController::class, 'deleteLogo'])->middleware('permission:business.manage');
        Route::get('/branches', [BranchController::class, 'index']);
        Route::post('/branches', [BranchController::class, 'store'])->middleware('permission:branches.manage');
        Route::put('/branches/{id}', [BranchController::class, 'update'])->middleware('permission:branches.manage');
        Route::post('/branches/{id}/qr/rotate', [BranchController::class, 'rotateQr'])->middleware('permission:branches.manage');

        // Customers
        Route::get('/customers', [CustomerController::class, 'index'])->middleware('permission:customers.view');
        Route::post('/customers', [CustomerController::class, 'store'])->middleware('permission:customers.manage');
        Route::get('/customers/{customerId}', [CustomerController::class, 'show'])->middleware('permission:customers.view');
        Route::put('/customers/{customerId}', [CustomerController::class, 'update'])->middleware('permission:customers.manage');
        Route::patch('/customers/{customerId}/status', [CustomerController::class, 'updateStatus'])->middleware('permission:customers.manage');

        // Check-Ins
        Route::get('/check-ins', [CheckInController::class, 'index'])->middleware('permission:checkins.view');
        Route::post('/check-ins/scan-customer', [CheckInController::class, 'scanCustomer'])->middleware(['permission:checkins.scan', 'throttle:60,1']);
        Route::post('/check-ins/{id}/check-out', [CheckInController::class, 'checkOut'])->middleware('permission:checkins.scan');

        // Sports, Services & Resources
        Route::get('/sports', [SportController::class, 'index']);
        Route::post('/sports', [SportController::class, 'store'])->middleware('permission:sports.manage');
        Route::put('/sports/{id}', [SportController::class, 'update'])->middleware('permission:sports.manage');
        Route::delete('/sports/{id}', [SportController::class, 'destroy'])->middleware('permission:sports.manage');

        Route::get('/services', [ServiceController::class, 'index']);
        Route::post('/services', [ServiceController::class, 'store'])->middleware('permission:services.manage');
        Route::put('/services/{id}', [ServiceController::class, 'update'])->middleware('permission:services.manage');
        Route::delete('/services/{id}', [ServiceController::class, 'destroy'])->middleware('permission:services.manage');

        Route::get('/resources', [ResourceController::class, 'index']);
        Route::post('/resources', [ResourceController::class, 'store'])->middleware('permission:resources.manage');
        Route::put('/resources/{id}', [ResourceController::class, 'update'])->middleware('permission:resources.manage');
        Route::delete('/resources/{id}', [ResourceController::class, 'destroy'])->middleware('permission:resources.manage');

        // Packages & Memberships
        Route::get('/packages', [PackageController::class, 'index']);
        Route::post('/packages', [PackageController::class, 'store'])->middleware('permission:packages.manage');
        Route::put('/packages/{id}', [PackageController::class, 'update'])->middleware('permission:packages.manage');
        Route::delete('/packages/{id}', [PackageController::class, 'destroy'])->middleware('permission:packages.manage');

        Route::get('/memberships', [MembershipController::class, 'index']);
        Route::post('/memberships', [MembershipController::class, 'store'])->middleware('permission:memberships.manage');
        Route::get('/memberships/{id}', [MembershipController::class, 'show']);
        Route::patch('/memberships/{id}/status', [MembershipController::class, 'updateStatus'])->middleware('permission:memberships.manage');
        Route::delete('/memberships/{id}', [MembershipController::class, 'destroy'])->middleware('super.admin');
        Route::post('/memberships/{id}/use', [MembershipController::class, 'useSession'])->middleware('permission:memberships.manage');

        // Bookings & Service Usages
        Route::get('/bookings/availability', [BookingController::class, 'checkAvailability'])->middleware('permission:bookings.view');
        Route::get('/bookings', [BookingController::class, 'index'])->middleware('permission:bookings.view');
        Route::post('/bookings', [BookingController::class, 'store'])->middleware('permission:bookings.manage');
        Route::patch('/bookings/{id}/status', [BookingController::class, 'updateStatus'])->middleware('permission:bookings.manage');

        Route::get('/service-usages', [ServiceUsageController::class, 'index']);
        Route::post('/service-usages', [ServiceUsageController::class, 'store'])->middleware('permission:service_usages.manage');

        // Transactions, Products (F&B) & Expenses
        Route::get('/transactions', [TransactionController::class, 'index'])->middleware('permission:transactions.view');
        Route::post('/transactions', [TransactionController::class, 'store'])->middleware('permission:transactions.create');
        Route::get('/transactions/{id}', [TransactionController::class, 'show'])->middleware('permission:transactions.view');
        Route::post('/transactions/{id}/payments', [TransactionController::class, 'addPayment'])->middleware('permission:transactions.create');
        Route::post('/transactions/{id}/refund', [TransactionController::class, 'refund'])->middleware('permission:transactions.refund');

        Route::get('/products', [ProductController::class, 'index']);
        Route::post('/products', [ProductController::class, 'store'])->middleware('permission:products.manage');
        Route::put('/products/{id}', [ProductController::class, 'update'])->middleware('permission:products.manage');
        Route::delete('/products/{id}', [ProductController::class, 'destroy'])->middleware('permission:products.manage');

        Route::get('/expenses', [ExpenseController::class, 'index'])->middleware('permission:expenses.view');
        Route::post('/expenses', [ExpenseController::class, 'store'])->middleware('permission:expenses.manage');
        Route::delete('/expenses/{id}', [ExpenseController::class, 'destroy'])->middleware('permission:expenses.manage');

        // Staff & Roles
        Route::get('/staff', [StaffController::class, 'index'])->middleware('permission:staff.manage');
        Route::post('/staff', [StaffController::class, 'store'])->middleware('permission:staff.manage');
        Route::put('/staff/{id}', [StaffController::class, 'update'])->middleware('permission:staff.manage');
        Route::get('/roles', [StaffController::class, 'roles'])->middleware('permission:staff.manage');
        Route::post('/roles', [StaffController::class, 'storeRole'])->middleware('permission:staff.manage');
        Route::put('/roles/{id}', [StaffController::class, 'updateRole'])->middleware('permission:staff.manage');

        // Reports (Sport Category Reporting)
        Route::get('/reports', [ReportController::class, 'index'])->middleware('permission:reports.view');
    });
});
