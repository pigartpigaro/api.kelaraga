# PLAN-03-MULTI-TENANT: Arsitektur Multi-Business & Isolasi Data

## 1. Tujuan
Menjamin isolasi data antar business dan antar branch dalam satu platform SaaS tanpa duplikasi akun user.

## 2. Mekanisme Tenant Context
- Setiap request operasional bisnis mengirimkan header `X-Business-Id` (dan opsional `X-Branch-Id`).
- Middleware `ResolveBusinessContext`:
  1. Memvalidasi bahwa user terautentikasi adalah anggota aktif (`business_users`) pada `business_id` tersebut (kecuali `is_super_admin`).
  2. Jika `X-Branch-Id` diberikan atau staff terikat pada `staff.branch_id` tertentu, memvalidasi bahwa branch milik business tersebut dan staff berwenang mengaksesnya.
  3. Menyimpan konteks aktif (`BusinessContext`) di service container agar semua Service/Controller membaca `business_id` dan `branch_id` dari server context, bukan dari input mentah frontend.
- Untuk endpoint **Customer App** (`/api/customer/*`), data diambil berdasarkan `auth()->user()->customer` dan divalidasi terhadap `business_customers`.

## 3. Acceptance Criteria
- Staff Business A mendapat HTTP 403/404 jika mencoba mengakses resource/customer/booking/transaksi milik Business B.
- Staff yang ditugaskan khusus ke Branch 1 tidak bisa mengakses atau memodifikasi data Branch 2.
- Satu user dapat mendaftar/bergabung sebagai customer di Business A dan Business B menggunakan satu akun login yang sama.
