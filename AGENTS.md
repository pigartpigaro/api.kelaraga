# AGENTS.md — Pedoman Backend Kelaraga (`api.kelaraga`)

Dokumen ini adalah pedoman **khusus backend** untuk **Kelaraga** (*Kelola Arena Olahraga*). Berlaku untuk seluruh Agent AI dan developer saat mengerjakan `api.kelaraga`.

----

## 1. Prinsip Arsitektur Backend

1. **Core System Generik & Sport-Agnostic**
   - **DILARANG** membuat sistem yang bergantung pada jenis olahraga tertentu secara arsitektural.
   - **DILARANG** membuat modul backend terpisah untuk Gym, Badminton, Padel, dll.
   - Semua jenis olahraga dikelola melalui konfigurasi entitas generik: `Business`, `Branch`, `Sport` (kategori), `Service`, `Resource`, `Package`, `Schedule`, `Booking`, `Membership`, `Transaction`, dan `ServiceUsage`.
   - Jenis olahraga (`sports`) berfungsi sebagai kategori/klasifikasi layanan yang terhubung ke `services.sport_id`.

2. **Multi-Tenant & Isolasi Data Ketat**
   - Satu akun `users` bersifat global: dapat menjadi `customer` di banyak business dan/atau `staff` di satu atau beberapa business dengan role berbeda.
   - **DILARANG** menduplikasi akun login saat user bergabung ke business baru.
   - Seluruh query operasional wajib dibatasi oleh `business_id` (dan `branch_id` sesuai kewenangan staff).
   - **DILARANG** mempercayai `business_id` atau `customer_id` dari payload frontend tanpa validasi backend terhadap akun yang terautentikasi dan keanggotaan/relasi bisnisnya.

3. **Pemisahan Domain Operasional**
   - **Check-in (`check_ins`)**: hanya mencatat kedatangan fisik. Tidak otomatis menjadi penggunaan layanan.
   - **Booking (`bookings`)**: reservasi layanan & resource pada jadwal tertentu.
   - **Transaction (`transactions`)**: aktivitas finansial (kasir, penjualan langsung, pembayaran booking, paket). Tidak semua transaksi berasal dari booking.
   - **Service Usage (`service_usages`)**: pencatatan layanan yang benar-benar digunakan.

4. **Larangan Mutlak Perintah Migrate Database**
   - **DILARANG KERAS** menjalankan `php artisan migrate`, `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, atau perintah migrasi/reset database apa pun di database mana pun.
   - Agent hanya boleh membuat file migrasi, lalu menginformasikan developer untuk menjalankannya sendiri.

---

## 2. Technology Stack Backend

- Laravel 13 (PHP 8.3+), MySQL 8
- REST API, JSON response (`Accept: application/json`)
- Laravel Sanctum (Token Auth)
- Form Request (validasi), API Resource (response), Policies & Middleware (`super.admin`, `permission:*`), Migration & Seeder
- CORS dinamis via `.env` (`CORS_ALLOWED_ORIGINS` di `config/cors.php`)
- Auto-complete reservasi lewat waktu, validasi slot tidak boleh sebelum hari ini (`BookingService`), & kunci pembatalan reservasi yang sudah memiliki pembayaran (`paid`)
- Check-in mandiri pelanggan (`customer_scan`) wajib memiliki paket membership aktif; pelanggan reservasi discan oleh pengelola (`staff_scan`) untuk memunculkan tagihan reservasi (`requires_booking_payment`) sebelum mencatat kedatangan
- Dukungan multi-cabang (`BusinessBranch`), langganan/trial per cabang (perpanjangan trial tersinkron antara usaha induk dan cabang), produk F&B, pengeluaran (`expenses`), serta soft-delete paket & hapus membership khusus Super Admin

---

## 2.1 Dokumen Perencanaan Backend (`docs/`)

- `docs/PLAN-00-FOUNDATION.md` — Fondasi & arsitektur modular
- `docs/PLAN-01-DATABASE.md` — Desain database & migrasi
- `docs/PLAN-02-AUTHENTICATION.md` — Autentikasi Sanctum & RBAC
- `docs/PLAN-03-MULTI-TENANT.md` — Multi-business & isolasi cabang
- `docs/PLAN-04-QR-CHECKIN.md` — Dual QR Code & Unified Check-in
- `docs/PLAN-05-CORE-MODULES.md` — Modul bisnis inti & laporan
- `docs/PLAN-08-TESTING.md` — Pengujian otomatis & seeder demo

---

## 3. Struktur Folder Wajib (`api.kelaraga/app/`)

Modular per domain bisnis (PSR-4 autoloaded):

```text
api.kelaraga/app/
├── Modules/
│   ├── Auth/
│   ├── Businesses/
│   ├── Branches/
│   ├── Customers/
│   ├── CheckIns/
│   ├── Sports/
│   ├── Services/
│   ├── Resources/
│   ├── Packages/
│   ├── Memberships/
│   ├── Bookings/
│   ├── ServiceUsages/
│   ├── Transactions/
│   ├── Staff/
│   ├── Dashboard/
│   └── Reports/
└── Shared/
    ├── Services/
    ├── Traits/
    ├── Middleware/
    └── Exceptions/
```

Setiap modul berisi `Controllers/`, `Requests/`, `Services/`, `Models/`, `Policies/`, `Resources/` sesuai kebutuhan.

---

## 4. Konvensi Kode

- Controller hanya menangani HTTP request/response.
- Validasi menggunakan Form Request.
- Business logic berada di Service.
- Response menggunakan API Resource.
- Otorisasi akses memakai Policy/Middleware yang memvalidasi keanggotaan & `business_id`/`branch_id` dari user terautentikasi.

---

## 5. Pelaporan Kategori Olahraga (Sport Category Reporting)

- Setiap `services` wajib memiliki `sport_id` (referensi ke `sports`).
- `booking_items`, `transaction_items`, dan `service_usages` menyimpan relasi ke `service_id` serta snapshot `sport_id` & `sport_name` untuk menjaga konsistensi histori laporan.
- Modul Reports wajib mendukung filter `business_id`, `branch_id`, `sport_id` (termasuk `All Sports`), `service_id`, `date_from`, `date_to`, dan `status`.
- Check-in tanpa booking/transaksi tidak boleh otomatis dikategorikan ke olahraga tertentu (dicatat sebagai *Unassigned Sport* pada laporan kunjungan).

---

## 6. Pengujian

- Test berada di `api.kelaraga/tests/` (Feature & Unit), dijalankan dengan PHPUnit.
- Wajib mencakup: autentikasi, isolasi multi-tenant, QR check-in, booking & transaksi, serta laporan kategori olahraga.

---

## 7. Indeks Dokumen Perencanaan

- [PLAN-00-FOUNDATION.md](../docs/PLAN-00-FOUNDATION.md) — Fondasi sistem, arsitektur modular, & struktur proyek
- [PLAN-01-DATABASE.md](../docs/PLAN-01-DATABASE.md) — Desain database relasional, ERD, & migrasi
- [PLAN-02-AUTHENTICATION.md](../docs/PLAN-02-AUTHENTICATION.md) — Autentikasi Sanctum, RBAC, & manajemen user global
- [PLAN-03-MULTI-TENANT.md](../docs/PLAN-03-MULTI-TENANT.md) — Arsitektur multi-business, isolasi tenant & branch
- [PLAN-04-QR-CHECKIN.md](../docs/PLAN-04-QR-CHECKIN.md) — Sistem Dual QR Code & Unified Check-in
- [PLAN-05-CORE-MODULES.md](../docs/PLAN-05-CORE-MODULES.md) — Modul bisnis inti & Sport Category Reporting
- [PLAN-07-PRINTER.md](../docs/PLAN-07-PRINTER.md) — Integrasi Bluetooth Thermal Printer ESC/POS 58mm/80mm
- [PLAN-08-TESTING.md](../docs/PLAN-08-TESTING.md) — Strategi pengujian otomatis, seeder demo, & Definition of Done
