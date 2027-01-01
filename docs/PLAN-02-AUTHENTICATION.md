# PLAN-02-AUTHENTICATION: Autentikasi, RBAC, & User Global

## 1. Tujuan
Membangun sistem autentikasi berbasis token menggunakan Laravel Sanctum serta otorisasi berbasis Role & Permission (RBAC) yang memisahkan Authentication, Authorization, Business Membership, dan Customer Relationship.

## 2. Alur Autentikasi & User Global
- `POST /api/auth/register`: Registrasi akun global `users` + otomatis membuat profil `customers` dan `customer_qr_codes` aktif.
- `POST /api/auth/login`: Mengembalikan Bearer token Sanctum beserta ringkasan profil user, daftar `businesses` (sebagai staff/owner), dan daftar `customer_businesses` (sebagai pelanggan).
- `POST /api/auth/logout`: Revoke token aktif.
- `GET /api/auth/me`: Mengambil profil user aktif, role/permissions pada business terpilih, dan profil customer.

## 3. Role & Permission
Role dasar yang disediakan per business:
- `platform_super_admin` (flag `users.is_super_admin`)
- `business_owner`
- `business_admin`
- `branch_manager`
- `staff`
- `cashier`
- `customer`

Permission dikelompokkan berdasarkan domain (`dashboard.view`, `business.manage`, `branches.manage`, `customers.view`, `customers.manage`, `checkins.scan`, `checkins.view`, `services.manage`, `resources.manage`, `packages.manage`, `memberships.manage`, `bookings.view`, `bookings.manage`, `service_usages.manage`, `transactions.create`, `transactions.refund`, `staff.manage`, `reports.view`).

## 4. Acceptance Criteria
- Password di-hash menggunakan Bcrypt/Argon2.
- Token Sanctum memvalidasi seluruh endpoint terproteksi.
- Pelanggan tidak dapat mengakses endpoint manajemen staff/bisnis.
- Staff hanya memiliki akses sesuai permission role-nya.
