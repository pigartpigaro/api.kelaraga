# PLAN-01-DATABASE: Desain Database Relasional & ERD

## 1. Tujuan
Merancang skema database relasional yang konsisten, ternormalisasi, mendukung isolasi multi-tenant, pelacakan kategori olahraga (`sports`), sistem Dual QR Check-in, booking tanpa konflik, membership, transaksi keuangan, dan audit log.

## 2. Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    users ||--o| customers : "has profile"
    users ||--o{ business_users : "member of"
    users ||--o{ staff : "employed as"
    businesses ||--o{ business_branches : "has"
    businesses ||--o{ business_users : "has"
    businesses ||--o{ business_customers : "has"
    businesses ||--o{ sports : "configures"
    businesses ||--o{ services : "offers"
    businesses ||--o{ resources : "owns"
    businesses ||--o{ packages : "sells"
    businesses ||--o{ bookings : "receives"
    businesses ||--o{ transactions : "records"
    businesses ||--o{ check_ins : "logs"

    customers ||--o{ business_customers : "joins"
    customers ||--o{ customer_qr_codes : "owns"
    customers ||--o{ check_ins : "performs"
    customers ||--o{ bookings : "makes"
    customers ||--o{ memberships : "holds"
    customers ||--o{ transactions : "pays"

    business_branches ||--o{ branch_qr_codes : "has"
    business_branches ||--o{ resources : "contains"
    business_branches ||--o{ check_ins : "at"
    business_branches ||--o{ bookings : "at"
    business_branches ||--o{ transactions : "at"

    sports ||--o{ services : "categorizes"
    services ||--o{ service_resources : "uses"
    resources ||--o{ service_resources : "assigned to"
    services ||--o{ service_schedules : "has"
    services ||--o{ booking_items : "booked in"
    services ||--o{ transaction_items : "sold in"
    services ||--o{ service_usages : "used in"

    packages ||--o{ package_items : "includes"
    packages ||--o{ memberships : "creates"
    memberships ||--o{ membership_usages : "tracks"

    bookings ||--o{ booking_items : "details"
    bookings ||--o{ service_usages : "fulfills"
    transactions ||--o{ transaction_items : "details"
    transactions ||--o{ payments : "paid by"
    transactions ||--o{ refunds : "refunded by"
```

## 3. Daftar Tabel & Kolom Utama

### A. Identity & Multi-Tenancy
1. `users`: `id`, `name`, `email` (unique), `phone` (nullable, index), `password`, `is_super_admin` (boolean), `is_active`, `remember_token`, `timestamps`.
2. `businesses`: `id`, `name`, `slug` (unique), `logo_url`, `email`, `phone`, `address`, `timezone`, `currency` (default `IDR`), `checkin_settings` (JSON: `cooldown_minutes`, `auto_checkout_hours`, `allow_customer_scan`, `allow_staff_scan`), `operational_settings` (JSON), `is_active`, `timestamps`, `softDeletes`.
3. `business_branches`: `id`, `business_id` (FK), `name`, `code`, `phone`, `address`, `city`, `operational_hours` (JSON), `is_active`, `timestamps`, `softDeletes`.
4. `roles`: `id`, `business_id` (nullable FK — null untuk system template), `name`, `slug`, `description`, `is_system`, `timestamps`.
5. `permissions`: `id`, `name`, `slug` (unique), `group`, `description`, `timestamps`.
6. `role_permissions`: `id`, `role_id` (FK), `permission_id` (FK), `timestamps` (unique `role_id, permission_id`).
7. `business_users`: `id`, `business_id` (FK), `user_id` (FK), `role_id` (FK), `is_active`, `joined_at`, `timestamps` (unique `business_id, user_id`).
8. `staff`: `id`, `business_id` (FK), `user_id` (FK), `branch_id` (nullable FK — null jika akses semua branch), `employee_code`, `position`, `is_active`, `timestamps` (unique `business_id, user_id`).
9. `customers`: `id`, `user_id` (unique FK), `full_name`, `phone`, `gender`, `birth_date`, `address`, `emergency_contact`, `timestamps`.
10. `business_customers`: `id`, `business_id` (FK), `customer_id` (FK), `member_code`, `status` (`active`, `inactive`, `suspended`), `notes`, `joined_at`, `timestamps` (unique `business_id, customer_id`).

### B. QR & Check-In
11. `customer_qr_codes`: `id`, `customer_id` (FK), `token` (unique, 64 char random), `is_active`, `issued_at`, `expires_at` (nullable), `revoked_at` (nullable), `timestamps`.
12. `branch_qr_codes`: `id`, `business_id` (FK), `branch_id` (FK), `token` (unique, 64 char random), `label`, `is_active`, `rotated_at`, `expires_at` (nullable), `revoked_at` (nullable), `timestamps`.
13. `check_ins`: `id`, `business_id` (FK), `branch_id` (FK), `customer_id` (FK), `qr_code_id` (nullable unsignedBigInteger), `qr_code_type` (`customer_qr`, `branch_qr`), `check_in_method` (`customer_scan`, `staff_scan`), `checked_in_at`, `checked_out_at` (nullable), `status` (`active`, `checked_out`, `cancelled`), `verified_by` (nullable FK `users.id`), `notes`, `timestamps`. Index: `(business_id, branch_id, customer_id, status)`.

### C. Sports, Services & Resources
14. `sports`: `id`, `business_id` (FK), `name`, `slug`, `icon`, `color`, `description`, `is_active`, `timestamps` (unique `business_id, slug`).
15. `services`: `id`, `business_id` (FK), `sport_id` (FK `sports`), `name`, `code`, `service_type` (`regular`, `court_rental`, `class`, `personal_training`, `facility_rental`), `description`, `price` (decimal 15,2), `duration_minutes` (integer), `capacity` (nullable integer), `requires_resource` (boolean), `requires_booking` (boolean), `config` (JSON), `is_active`, `timestamps`, `softDeletes`.
16. `resources`: `id`, `business_id` (FK), `branch_id` (FK), `name`, `resource_type` (`court`, `studio`, `gym_area`, `pool`, `room`, `other`), `capacity`, `status` (`available`, `maintenance`, `inactive`), `description`, `timestamps`, `softDeletes`.
17. `service_resources`: `id`, `service_id` (FK), `resource_id` (FK), `timestamps` (unique `service_id, resource_id`).
18. `service_schedules`: `id`, `business_id` (FK), `branch_id` (FK), `service_id` (FK), `resource_id` (nullable FK), `day_of_week` (tinyint 0-6), `start_time`, `end_time`, `is_active`, `timestamps`.

### D. Packages & Memberships
19. `packages`: `id`, `business_id` (FK), `name`, `description`, `package_type` (`duration`, `session`, `quota`, `combo`), `price` (decimal 15,2), `validity_days` (nullable int), `total_sessions` (nullable int), `usage_limit_per_day` (nullable int), `is_active`, `timestamps`, `softDeletes`.
20. `package_items`: `id`, `package_id` (FK), `service_id` (FK), `session_quota` (nullable int), `timestamps`.
21. `memberships`: `id`, `business_id` (FK), `customer_id` (FK), `package_id` (FK), `status` (`active`, `expired`, `exhausted`, `cancelled`), `starts_at`, `ends_at` (nullable), `remaining_sessions` (nullable int), `timestamps`.
22. `membership_usages`: `id`, `business_id` (FK), `membership_id` (FK), `service_id` (FK), `service_usage_id` (nullable FK), `sessions_used` (int default 1), `used_at`, `notes`, `timestamps`.

### E. Bookings & Service Usages
23. `bookings`: `id`, `business_id` (FK), `branch_id` (FK), `customer_id` (FK), `booking_code` (unique), `booking_source` (`customer_app`, `staff_walk_in`, `admin`), `status` (`pending`, `confirmed`, `cancelled`, `completed`, `no_show`), `scheduled_date` (date), `start_time` (datetime), `end_time` (datetime), `total_amount` (decimal 15,2), `notes`, `cancelled_reason`, `created_by` (nullable FK `users`), `timestamps`, `softDeletes`.
24. `booking_items`: `id`, `booking_id` (FK), `service_id` (FK), `sport_id` (FK `sports`), `sport_name` (string snapshot), `resource_id` (nullable FK), `quantity` (int default 1), `unit_price` (decimal 15,2), `subtotal` (decimal 15,2), `start_time` (datetime), `end_time` (datetime), `timestamps`.
25. `service_usages`: `id`, `business_id` (FK), `branch_id` (FK), `customer_id` (FK), `service_id` (FK), `sport_id` (FK `sports`), `sport_name` (string snapshot), `resource_id` (nullable FK), `booking_id` (nullable FK), `transaction_id` (nullable FK), `membership_id` (nullable FK), `check_in_id` (nullable FK), `used_at` (datetime), `quantity` (int default 1), `status` (`in_progress`, `completed`, `cancelled`), `recorded_by` (nullable FK `users`), `notes`, `timestamps`.

### F. Transactions, Payments & Refunds
26. `transactions`: `id`, `business_id` (FK), `branch_id` (FK), `customer_id` (nullable FK), `booking_id` (nullable FK), `invoice_number` (unique), `status` (`pending`, `partial`, `paid`, `refunded`, `void`), `subtotal` (decimal 15,2), `discount_amount` (decimal 15,2 default 0), `tax_amount` (decimal 15,2 default 0), `total_amount` (decimal 15,2), `paid_amount` (decimal 15,2 default 0), `cashier_id` (nullable FK `users`), `notes`, `paid_at` (nullable), `timestamps`, `softDeletes`.
27. `transaction_items`: `id`, `transaction_id` (FK), `item_type` (`service`, `package`, `membership`, `booking`, `other`), `service_id` (nullable FK), `package_id` (nullable FK), `sport_id` (nullable FK `sports`), `sport_name` (nullable string snapshot), `item_name` (string snapshot), `quantity` (int), `unit_price` (decimal 15,2), `discount_amount` (decimal 15,2 default 0), `subtotal` (decimal 15,2), `timestamps`.
28. `payments`: `id`, `business_id` (FK), `transaction_id` (FK), `payment_method` (`cash`, `qris`, `transfer`, `card`, `ewallet`, `other`), `amount` (decimal 15,2), `reference_number` (nullable), `status` (`success`, `pending`, `failed`), `paid_at`, `received_by` (nullable FK `users`), `notes`, `timestamps`.
29. `refunds`: `id`, `business_id` (FK), `transaction_id` (FK), `amount` (decimal 15,2), `reason`, `refunded_by` (FK `users`), `refunded_at`, `timestamps`.

### G. Operational Logs & Notifications
30. `activity_logs`: `id`, `business_id` (nullable FK), `branch_id` (nullable FK), `user_id` (nullable FK), `action`, `subject_type`, `subject_id`, `properties` (JSON), `ip_address`, `created_at`.
31. `notifications`: `id`, `business_id` (nullable FK), `user_id` (FK), `title`, `body`, `type`, `data` (JSON), `read_at` (nullable), `timestamps`.

## 4. Aturan Integritas Database
- Seluruh proses finansial (`transactions`, `payments`, `refunds`) dan reservasi (`bookings`, `booking_items`) wajib dibungkus `DB::transaction()`.
- Pencegahan double booking menggunakan `lockForUpdate()` pada query overlap `booking_items` untuk `resource_id` yang sama pada status aktif (`pending`, `confirmed`).
- Semua nilai uang menggunakan `decimal(15, 2)`.

## 5. Acceptance Criteria
- Semua migrasi berjalan bersih (`php artisan migrate:fresh --seed`).
- Foreign key dan index terpasang lengkap.
- Snapshot `sport_id` dan `sport_name` tersimpan di `booking_items`, `transaction_items`, dan `service_usages`.
