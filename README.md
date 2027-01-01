# Kelaraga API (`api.kelaraga`)

Backend REST API untuk platform SaaS manajemen terpadu penyedia layanan & fasilitas olahraga (**Kelaraga** — *Kelola Arena Olahraga*).

## Tech Stack
- **Laravel 13** (PHP 8.3+), **MySQL 8**
- **Laravel Sanctum** (Token Auth) & RBAC (`super.admin`, `permission:*`)
- Arsitektur modular (`app/Modules/*`), generik & sport-agnostic, multi-tenant + multi-cabang

## Menjalankan di Lokal
1. **Database MySQL 8** (via lokal/Laragon/Herd atau Docker):
   ```bash
   docker compose up -d
   ```
2. **Setup Laravel:**
   ```bash
   cp .env.example .env
   composer install
   php artisan key:generate
   php artisan migrate --seed
   php artisan storage:link
   php artisan serve
   ```
3. **Jalankan Test:**
   ```bash
   php artisan test
   ```

## Deploy Production (aaPanel + Git Webhook)
- **Running directory:** `/public`
- **URL Rewrite:** `laravel5`
- Pastikan `.env` production mengatur `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, kredensial `DB_*`, dan `CORS_ALLOWED_ORIGINS=https://domain-frontend-anda`.
- Skrip deploy otomatis setelah `git pull`:
  ```bash
  composer install --no-dev --optimize-autoloader
  php artisan migrate --force
  php artisan config:clear
  php artisan route:clear
  ```

## Dokumentasi
- Pedoman arsitektur & rule backend: [AGENTS.md](AGENTS.md)
- Dokumen perencanaan: folder [docs/](docs/)
