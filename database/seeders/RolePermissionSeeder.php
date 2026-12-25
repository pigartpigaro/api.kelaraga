<?php

namespace Database\Seeders;

use App\Modules\Staff\Models\Permission;
use App\Modules\Staff\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['slug' => 'dashboard.view', 'name' => 'Lihat Dashboard', 'group' => 'dashboard'],
            ['slug' => 'business.manage', 'name' => 'Kelola Profil Business', 'group' => 'business'],
            ['slug' => 'branches.manage', 'name' => 'Kelola Cabang & QR Cabang', 'group' => 'branches'],
            ['slug' => 'customers.view', 'name' => 'Lihat Pelanggan', 'group' => 'customers'],
            ['slug' => 'customers.manage', 'name' => 'Kelola Pelanggan', 'group' => 'customers'],
            ['slug' => 'checkins.view', 'name' => 'Lihat Riwayat Check-in', 'group' => 'checkins'],
            ['slug' => 'checkins.scan', 'name' => 'Scan QR & Check-in Pelanggan', 'group' => 'checkins'],
            ['slug' => 'sports.manage', 'name' => 'Kelola Kategori Olahraga', 'group' => 'sports'],
            ['slug' => 'services.manage', 'name' => 'Kelola Layanan', 'group' => 'services'],
            ['slug' => 'resources.manage', 'name' => 'Kelola Fasilitas/Resource', 'group' => 'resources'],
            ['slug' => 'packages.manage', 'name' => 'Kelola Paket', 'group' => 'packages'],
            ['slug' => 'memberships.manage', 'name' => 'Kelola Membership', 'group' => 'memberships'],
            ['slug' => 'bookings.view', 'name' => 'Lihat Booking', 'group' => 'bookings'],
            ['slug' => 'bookings.manage', 'name' => 'Kelola Booking', 'group' => 'bookings'],
            ['slug' => 'service_usages.manage', 'name' => 'Catat Penggunaan Layanan', 'group' => 'service_usages'],
            ['slug' => 'transactions.view', 'name' => 'Lihat Transaksi', 'group' => 'transactions'],
            ['slug' => 'transactions.create', 'name' => 'Buat Transaksi & Pembayaran', 'group' => 'transactions'],
            ['slug' => 'transactions.refund', 'name' => 'Proses Refund', 'group' => 'transactions'],
            ['slug' => 'expenses.view', 'name' => 'Lihat Pengeluaran Usaha', 'group' => 'expenses'],
            ['slug' => 'expenses.manage', 'name' => 'Catat & Hapus Pengeluaran', 'group' => 'expenses'],
            ['slug' => 'products.manage', 'name' => 'Kelola Produk & F&B', 'group' => 'products'],
            ['slug' => 'staff.manage', 'name' => 'Kelola Staff & Role', 'group' => 'staff'],
            ['slug' => 'reports.view', 'name' => 'Lihat Laporan', 'group' => 'reports'],
        ];

        $permissionMap = [];
        foreach ($permissions as $item) {
            $perm = Permission::updateOrCreate(['slug' => $item['slug']], $item);
            $permissionMap[$perm->slug] = $perm->id;
        }

        $roles = [
            'business_owner' => [
                'name' => 'Business Owner',
                'description' => 'Pemilik usaha dengan akses penuh ke seluruh cabang dan modul.',
                'permissions' => array_keys($permissionMap),
            ],
            'business_admin' => [
                'name' => 'Business Admin',
                'description' => 'Administrator operasional usaha.',
                'permissions' => array_values(array_diff(array_keys($permissionMap), ['business.manage'])),
            ],
            'branch_manager' => [
                'name' => 'Branch Manager',
                'description' => 'Manajer cabang tertentu.',
                'permissions' => [
                    'dashboard.view', 'customers.view', 'customers.manage', 'checkins.view', 'checkins.scan',
                    'services.manage', 'resources.manage', 'packages.manage', 'memberships.manage',
                    'bookings.view', 'bookings.manage', 'service_usages.manage', 'transactions.view',
                    'transactions.create', 'transactions.refund', 'expenses.view', 'expenses.manage',
                    'products.manage', 'reports.view',
                ],
            ],
            'staff' => [
                'name' => 'Staff',
                'description' => 'Petugas operasional lapangan & check-in.',
                'permissions' => [
                    'dashboard.view', 'customers.view', 'checkins.view', 'checkins.scan',
                    'bookings.view', 'bookings.manage', 'service_usages.manage',
                ],
            ],
            'cashier' => [
                'name' => 'Cashier',
                'description' => 'Petugas kasir & pembayaran.',
                'permissions' => [
                    'dashboard.view', 'customers.view', 'checkins.view', 'checkins.scan',
                    'bookings.view', 'transactions.view', 'transactions.create',
                ],
            ],
        ];

        foreach ($roles as $slug => $data) {
            $role = Role::updateOrCreate(
                ['business_id' => null, 'slug' => $slug],
                [
                    'name' => $data['name'],
                    'description' => $data['description'],
                    'is_system' => true,
                ]
            );

            $permIds = array_map(fn ($p) => $permissionMap[$p], $data['permissions']);
            $role->permissions()->sync($permIds);
        }
    }
}
