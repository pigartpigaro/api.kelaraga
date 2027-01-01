# PLAN-05-CORE-MODULES: Modul Bisnis Inti & Sport Category Reporting

## 1. Tujuan
Mengimplementasikan seluruh modul operasional generik dan sistem pelaporan berbasis kategori olahraga (`sports`) yang konsisten dan akurat.

## 2. Daftar Modul Backend (`app/Modules/`)
1. **Dashboard**: Ringkasan pengunjung hari ini, total booking, total transaksi, total pendapatan, member aktif, aktivitas terbaru, status fasilitas, grafik pendapatan, statistik branch & layanan (terfilter `business_id` & `branch_id`).
2. **Businesses & Branches**: Profil usaha, pengaturan operasional & check-in, multi-cabang, rotasi QR cabang.
3. **Customers**: Daftar pelanggan business (`business_customers`), profil global, status, riwayat kunjungan, booking, membership, dan transaksi.
4. **Sports**: Pengelolaan kategori olahraga per business (Gym, Badminton, Padel, Futsal, Yoga, Senam, dll.).
5. **Services**: Layanan generik terhubung ke `sport_id`, tipe layanan, harga, durasi, kapasitas, relasi `resources`.
6. **Resources**: Fasilitas fisik per branch (lapangan, studio, area fitness, kolam, ruangan) beserta kapasitas dan status.
7. **Packages & Memberships**: Paket durasi/sesi/kuota/kombinasi, aktivasi membership pelanggan, pemotongan & histori penggunaan (`membership_usages`).
8. **Bookings & Schedules**: Kalender booking, walk-in & app booking, validasi bentrok resource (`lockForUpdate`), reschedule, cancel, no-show, complete.
9. **Service Usages**: Pencatatan pemakaian layanan nyata yang dapat terhubung ke `booking_id`, `transaction_id`, `membership_id`, atau `check_in_id`.
10. **Transactions & Payments**: Kasir POS, penjualan layanan/paket/booking, diskon, multi-payment (`payments`), cetak struk, dan `refunds`.
11. **Staff & Roles**: Manajemen karyawan, penugasan branch, role & permission dinamis.
12. **Reports (Sport Category Reporting)**:
    - Filter wajib: `business_id`, `branch_id`, `sport_id` (`all` atau ID spesifik), `service_id`, `date_from`, `date_to`, `status`.
    - Jenis laporan: Overall Business, Sport Category, Service, Branch, Customer Visit (memisahkan kunjungan terkait aktivitas sport vs *Unassigned Sport*), Booking, Transaction, Revenue, Membership, dan Service Usage.

## 3. Aturan Konsistensi Laporan
- Pendapatan dihitung dari `transactions` (status `paid` / `partial` atau `transaction_items` terkait yang valid, dikurangi `refunds`) — tidak menghitung pembayaran ganda.
- Check-in tanpa booking/transaksi tidak digandakan ke semua kategori olahraga; masuk kategori `Unassigned Sport`.
- Laporan `All Sports` = jumlah seluruh kategori + `Unassigned Sport` (untuk check-in umum).

## 4. Acceptance Criteria
- Seluruh modul terhubung ke database via REST API.
- Double booking pada resource & waktu yang sama selalu ditolak.
- Laporan per kategori olahraga dan keseluruhan menghasilkan angka yang konsisten.
