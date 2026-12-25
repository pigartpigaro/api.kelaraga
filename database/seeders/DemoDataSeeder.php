<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingItem;
use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Businesses\Models\Business;
use App\Modules\Businesses\Models\BusinessUser;
use App\Modules\CheckIns\Models\BranchQrCode;
use App\Modules\CheckIns\Models\CheckIn;
use App\Modules\CheckIns\Models\CustomerQrCode;
use App\Modules\Customers\Models\BusinessCustomer;
use App\Modules\Customers\Models\Customer;
use App\Modules\Memberships\Models\Membership;
use App\Modules\Packages\Models\Package;
use App\Modules\Packages\Models\PackageItem;
use App\Modules\Products\Models\Product;
use App\Modules\Resources\Models\Resource;
use App\Modules\Services\Models\Service;
use App\Modules\ServiceUsages\Models\ServiceUsage;
use App\Modules\Sports\Models\Sport;
use App\Modules\Staff\Models\Role;
use App\Modules\Staff\Models\Staff;
use App\Modules\Transactions\Models\Expense;
use App\Modules\Transactions\Models\Payment;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Transactions\Models\TransactionItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $ownerRole = Role::where('slug', 'business_owner')->whereNull('business_id')->firstOrFail();
        $staffRole = Role::where('slug', 'staff')->whereNull('business_id')->firstOrFail();

        // Multi-business Customer: Budi
        $budiUser = User::updateOrCreate(
            ['username' => 'budi'],
            [
                'name' => 'Budi Santoso',
                'email' => 'budi@kelaraga.test',
                'phone' => '081234567890',
                'password' => Hash::make('password'),
                'is_active' => true,
            ]
        );
        $budiCustomer = Customer::updateOrCreate(
            ['user_id' => $budiUser->id],
            [
                'full_name' => 'Budi Santoso',
                'phone' => '081234567890',
                'gender' => 'male',
                'address' => 'Jl. Merdeka No. 10, Jakarta',
            ]
        );
        CustomerQrCode::updateOrCreate(
            ['customer_id' => $budiCustomer->id, 'is_active' => true],
            [
                'token' => bin2hex(random_bytes(24)),
                'issued_at' => now(),
            ]
        );

        // ==========================================
        // BUSINESS A: Arena Sehat Sentosa (Gym & Badminton)
        // ==========================================
        $ownerA = User::updateOrCreate(
            ['username' => 'owner_a'],
            [
                'name' => 'Andi Wijaya',
                'email' => 'owner.a@kelaraga.test',
                'phone' => '081200000001',
                'password' => Hash::make('password'),
                'is_active' => true,
            ]
        );
        $staffA = User::updateOrCreate(
            ['username' => 'staff_a'],
            [
                'name' => 'Rina Petugas',
                'email' => 'staff.a@kelaraga.test',
                'phone' => '081200000002',
                'password' => Hash::make('password'),
                'is_active' => true,
            ]
        );

        $bizA = Business::updateOrCreate(
            ['slug' => 'arena-sehat-sentosa'],
            [
                'name' => 'Arena Sehat Sentosa',
                'email' => 'hello@arenasehat.test',
                'phone' => '021-5550101',
                'address' => 'Jl. Sudirman Kav. 25, Jakarta',
                'checkin_settings' => [
                    'cooldown_minutes' => 60,
                    'allow_customer_scan' => true,
                    'allow_staff_scan' => true,
                ],
                'is_active' => true,
            ]
        );

        $branchA1 = BusinessBranch::updateOrCreate(
            ['business_id' => $bizA->id, 'code' => 'ASS-PUSAT'],
            ['name' => 'Cabang Pusat', 'city' => 'Jakarta Pusat', 'address' => 'Jl. Sudirman Kav. 25', 'is_active' => true]
        );
        $branchA2 = BusinessBranch::updateOrCreate(
            ['business_id' => $bizA->id, 'code' => 'ASS-TIMUR'],
            ['name' => 'Cabang Timur', 'city' => 'Jakarta Timur', 'address' => 'Jl. Pemuda No. 88', 'is_active' => true]
        );

        BranchQrCode::updateOrCreate(
            ['business_id' => $bizA->id, 'branch_id' => $branchA1->id, 'is_active' => true],
            ['token' => bin2hex(random_bytes(24)), 'label' => 'Lobby Utama Pusat', 'rotated_at' => now()]
        );
        BranchQrCode::updateOrCreate(
            ['business_id' => $bizA->id, 'branch_id' => $branchA2->id, 'is_active' => true],
            ['token' => bin2hex(random_bytes(24)), 'label' => 'Lobby Timur', 'rotated_at' => now()]
        );

        BusinessUser::updateOrCreate(['business_id' => $bizA->id, 'user_id' => $ownerA->id], ['role_id' => $ownerRole->id, 'joined_at' => now()]);
        Staff::updateOrCreate(['business_id' => $bizA->id, 'user_id' => $ownerA->id], ['branch_id' => null, 'employee_code' => 'OWN-A1', 'position' => 'Owner']);

        BusinessUser::updateOrCreate(['business_id' => $bizA->id, 'user_id' => $staffA->id], ['role_id' => $staffRole->id, 'joined_at' => now()]);
        Staff::updateOrCreate(['business_id' => $bizA->id, 'user_id' => $staffA->id], ['branch_id' => $branchA1->id, 'employee_code' => 'STF-A1', 'position' => 'Front Desk']);

        BusinessCustomer::updateOrCreate(
            ['business_id' => $bizA->id, 'customer_id' => $budiCustomer->id],
            ['member_code' => BusinessCustomer::generateMemberCode($bizA, $budiCustomer->id), 'status' => 'active', 'joined_at' => now()->subDays(15)]
        );

        $sportGym = Sport::updateOrCreate(['business_id' => $bizA->id, 'slug' => 'gym'], ['name' => 'Gym', 'icon' => 'fitness_center', 'color' => '#E6A800']);
        $sportBadminton = Sport::updateOrCreate(['business_id' => $bizA->id, 'slug' => 'badminton'], ['name' => 'Badminton', 'icon' => 'sports_tennis', 'color' => '#22C55E']);

        $resGym = Resource::updateOrCreate(['business_id' => $bizA->id, 'branch_id' => $branchA1->id, 'name' => 'Area Fitness Utama'], ['resource_type' => 'gym_area', 'capacity' => 50, 'status' => 'available']);
        $resCourt1 = Resource::updateOrCreate(['business_id' => $bizA->id, 'branch_id' => $branchA1->id, 'name' => 'Court Badminton A'], ['resource_type' => 'court', 'capacity' => 4, 'status' => 'available']);
        $resCourt2 = Resource::updateOrCreate(['business_id' => $bizA->id, 'branch_id' => $branchA1->id, 'name' => 'Court Badminton B'], ['resource_type' => 'court', 'capacity' => 4, 'status' => 'available']);

        $svcGymDaily = Service::updateOrCreate(
            ['business_id' => $bizA->id, 'code' => 'GYM-DAY'],
            ['sport_id' => $sportGym->id, 'name' => 'Fitness Reguler Harian', 'service_type' => 'regular', 'price' => 75000, 'duration_minutes' => 120, 'requires_resource' => false, 'requires_booking' => false]
        );
        $svcBadminton = Service::updateOrCreate(
            ['business_id' => $bizA->id, 'code' => 'BDM-CRT'],
            ['sport_id' => $sportBadminton->id, 'name' => 'Sewa Lapangan Badminton (1 Jam)', 'service_type' => 'court_rental', 'price' => 120000, 'duration_minutes' => 60, 'requires_resource' => true, 'requires_booking' => true]
        );
        $svcBadminton->resources()->syncWithoutDetaching([$resCourt1->id, $resCourt2->id]);

        $pkgGym = Package::updateOrCreate(
            ['business_id' => $bizA->id, 'name' => 'Membership Gym Bulanan'],
            ['package_type' => 'duration', 'price' => 450000, 'validity_days' => 30, 'is_active' => true]
        );
        PackageItem::updateOrCreate(['package_id' => $pkgGym->id, 'service_id' => $svcGymDaily->id]);

        $pkgBadminton = Package::updateOrCreate(
            ['business_id' => $bizA->id, 'name' => 'Paket 10 Sesi Badminton'],
            ['package_type' => 'session', 'price' => 1000000, 'validity_days' => 90, 'total_sessions' => 10, 'is_active' => true]
        );
        PackageItem::updateOrCreate(['package_id' => $pkgBadminton->id, 'service_id' => $svcBadminton->id, 'session_quota' => 10]);

        $membershipBudi = Membership::updateOrCreate(
            ['business_id' => $bizA->id, 'customer_id' => $budiCustomer->id, 'package_id' => $pkgBadminton->id],
            ['status' => 'active', 'starts_at' => now()->subDays(5), 'ends_at' => now()->addDays(85), 'remaining_sessions' => 8]
        );

        // Sample Booking + Transaction + ServiceUsage + CheckIn for Business A
        $bookingA = Booking::updateOrCreate(
            ['booking_code' => 'BK-DEMO-001'],
            [
                'business_id' => $bizA->id,
                'branch_id' => $branchA1->id,
                'customer_id' => $budiCustomer->id,
                'booking_source' => 'customer_app',
                'status' => 'completed',
                'scheduled_date' => today(),
                'start_time' => today()->setTime(16, 0),
                'end_time' => today()->setTime(17, 0),
                'total_amount' => 120000,
                'created_by' => $budiUser->id,
            ]
        );
        BookingItem::updateOrCreate(
            ['booking_id' => $bookingA->id, 'service_id' => $svcBadminton->id],
            [
                'sport_id' => $sportBadminton->id,
                'sport_name' => $sportBadminton->name,
                'resource_id' => $resCourt1->id,
                'quantity' => 1,
                'unit_price' => 120000,
                'subtotal' => 120000,
                'start_time' => today()->setTime(16, 0),
                'end_time' => today()->setTime(17, 0),
            ]
        );

        $trxA = Transaction::updateOrCreate(
            ['invoice_number' => 'INV-DEMO-001'],
            [
                'business_id' => $bizA->id,
                'branch_id' => $branchA1->id,
                'customer_id' => $budiCustomer->id,
                'booking_id' => $bookingA->id,
                'status' => 'paid',
                'subtotal' => 120000,
                'total_amount' => 120000,
                'paid_amount' => 120000,
                'cashier_id' => $staffA->id,
                'paid_at' => now()->subHours(2),
            ]
        );
        TransactionItem::updateOrCreate(
            ['transaction_id' => $trxA->id, 'item_name' => $svcBadminton->name],
            [
                'item_type' => 'booking',
                'service_id' => $svcBadminton->id,
                'sport_id' => $sportBadminton->id,
                'sport_name' => $sportBadminton->name,
                'quantity' => 1,
                'unit_price' => 120000,
                'subtotal' => 120000,
            ]
        );
        Payment::updateOrCreate(
            ['transaction_id' => $trxA->id, 'reference_number' => 'QRIS-DEMO-001'],
            [
                'business_id' => $bizA->id,
                'payment_method' => 'qris',
                'amount' => 120000,
                'status' => 'success',
                'paid_at' => now()->subHours(2),
                'received_by' => $staffA->id,
            ]
        );

        $checkInA = CheckIn::updateOrCreate(
            ['business_id' => $bizA->id, 'branch_id' => $branchA1->id, 'customer_id' => $budiCustomer->id, 'status' => 'checked_out'],
            [
                'qr_code_type' => 'branch_qr',
                'check_in_method' => 'customer_scan',
                'checked_in_at' => now()->subHours(3),
                'checked_out_at' => now()->subHours(1),
            ]
        );

        ServiceUsage::updateOrCreate(
            ['booking_id' => $bookingA->id, 'service_id' => $svcBadminton->id],
            [
                'business_id' => $bizA->id,
                'branch_id' => $branchA1->id,
                'customer_id' => $budiCustomer->id,
                'sport_id' => $sportBadminton->id,
                'sport_name' => $sportBadminton->name,
                'resource_id' => $resCourt1->id,
                'transaction_id' => $trxA->id,
                'check_in_id' => $checkInA->id,
                'used_at' => now()->subHours(2),
                'quantity' => 1,
                'status' => 'completed',
                'recorded_by' => $staffA->id,
            ]
        );

        Product::updateOrCreate(
            ['business_id' => $bizA->id, 'name' => 'Air Mineral 600ml'],
            ['category' => 'beverage', 'price' => 6000, 'stock' => 48, 'track_stock' => true, 'is_active' => true]
        );
        Product::updateOrCreate(
            ['business_id' => $bizA->id, 'name' => 'Isotonic Sport Drink'],
            ['category' => 'beverage', 'price' => 12000, 'stock' => 24, 'track_stock' => true, 'is_active' => true]
        );
        Product::updateOrCreate(
            ['business_id' => $bizA->id, 'name' => 'Protein Shake'],
            ['category' => 'food', 'price' => 35000, 'stock' => 15, 'track_stock' => true, 'is_active' => true]
        );

        Expense::updateOrCreate(
            ['business_id' => $bizA->id, 'title' => 'Pembelian Stok Minuman & Es'],
            [
                'branch_id' => $branchA1->id,
                'category' => 'supplies',
                'amount' => 150000,
                'expense_date' => today(),
                'payment_method' => 'cash',
                'recorded_by' => $staffA->id,
            ]
        );

        // ==========================================
        // BUSINESS B: Padel & Senam Harmoni
        // ==========================================
        $ownerB = User::updateOrCreate(
            ['username' => 'owner_b'],
            [
                'name' => 'Sinta Dewi',
                'email' => 'owner.b@kelaraga.test',
                'phone' => '081300000001',
                'password' => Hash::make('password'),
                'is_active' => true,
            ]
        );

        $bizB = Business::updateOrCreate(
            ['slug' => 'padel-senam-harmoni'],
            [
                'name' => 'Padel & Senam Harmoni',
                'email' => 'info@harmoni.test',
                'phone' => '021-7770202',
                'address' => 'Jl. Kemang Raya No. 45, Jakarta Selatan',
                'checkin_settings' => [
                    'cooldown_minutes' => 45,
                    'allow_customer_scan' => true,
                    'allow_staff_scan' => true,
                ],
                'is_active' => true,
            ]
        );

        $branchB1 = BusinessBranch::updateOrCreate(
            ['business_id' => $bizB->id, 'code' => 'PSH-UTAMA'],
            ['name' => 'Cabang Kemang', 'city' => 'Jakarta Selatan', 'address' => 'Jl. Kemang Raya No. 45', 'is_active' => true]
        );

        BranchQrCode::updateOrCreate(
            ['business_id' => $bizB->id, 'branch_id' => $branchB1->id, 'is_active' => true],
            ['token' => bin2hex(random_bytes(24)), 'label' => 'Resepsionis Kemang', 'rotated_at' => now()]
        );

        BusinessUser::updateOrCreate(['business_id' => $bizB->id, 'user_id' => $ownerB->id], ['role_id' => $ownerRole->id, 'joined_at' => now()]);
        Staff::updateOrCreate(['business_id' => $bizB->id, 'user_id' => $ownerB->id], ['branch_id' => null, 'employee_code' => 'OWN-B1', 'position' => 'Owner']);

        BusinessCustomer::updateOrCreate(
            ['business_id' => $bizB->id, 'customer_id' => $budiCustomer->id],
            ['member_code' => 'PSH-CUST-001', 'status' => 'active', 'joined_at' => now()->subDays(3)]
        );

        $sportPadel = Sport::updateOrCreate(['business_id' => $bizB->id, 'slug' => 'padel'], ['name' => 'Padel', 'icon' => 'sports_baseball', 'color' => '#F2C14E']);
        $sportSenam = Sport::updateOrCreate(['business_id' => $bizB->id, 'slug' => 'studio-senam'], ['name' => 'Studio Senam', 'icon' => 'self_improvement', 'color' => '#EC4899']);

        $resPadel1 = Resource::updateOrCreate(['business_id' => $bizB->id, 'branch_id' => $branchB1->id, 'name' => 'Padel Court 1'], ['resource_type' => 'court', 'capacity' => 4, 'status' => 'available']);
        $resStudio = Resource::updateOrCreate(['business_id' => $bizB->id, 'branch_id' => $branchB1->id, 'name' => 'Studio Harmoni'], ['resource_type' => 'studio', 'capacity' => 25, 'status' => 'available']);

        $svcPadel = Service::updateOrCreate(
            ['business_id' => $bizB->id, 'code' => 'PDL-CRT'],
            ['sport_id' => $sportPadel->id, 'name' => 'Sewa Lapangan Padel (1 Jam)', 'service_type' => 'court_rental', 'price' => 350000, 'duration_minutes' => 60, 'requires_resource' => true, 'requires_booking' => true]
        );
        $svcPadel->resources()->syncWithoutDetaching([$resPadel1->id]);

        $svcSenam = Service::updateOrCreate(
            ['business_id' => $bizB->id, 'code' => 'SNM-CLS'],
            ['sport_id' => $sportSenam->id, 'name' => 'Kelas Senam Aerobik', 'service_type' => 'class', 'price' => 85000, 'duration_minutes' => 60, 'capacity' => 25, 'requires_resource' => true, 'requires_booking' => true]
        );
        $svcSenam->resources()->syncWithoutDetaching([$resStudio->id]);
    }
}
