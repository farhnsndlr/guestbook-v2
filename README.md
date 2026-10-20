# Portal Layanan Ditdaya (Buku Tamu v2)

Portal Layanan Ditdaya adalah aplikasi web pengelolaan buku tamu, kunjungan langsung (_walk-in_), janji temu (_appointment_), dan alur penugasan petugas (_PIC assignment_) di lingkungan Direktorat Sumber Daya, Kemdiktisaintek.

### Tech Stack

- **Backend**: PHP ^8.3 (Laravel 13), Laravel Fortify, Spatie Permission, Inertia Laravel v3.
- **Frontend**: React 19, Inertia.js React v3, Tailwind CSS v4, Vite 8.
- **Database**: SQLite (default lokal) atau MySQL 8.0+.

---

## Requirements

- **PHP**: `^8.3` atau lebih baru (ekstensi: `pdo`, `mbstring`, `openssl`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, `curl`, `zip`, `gd`).
- **Composer**: `2.x`.
- **Node.js**: `^20.x` atau `^22.x` (LTS).
- **npm**: `10.x` atau lebih baru.
- **Database**: SQLite (lokal) atau MySQL 8.0+ / MariaDB 10.4+ (staging/production).

---

## Local Development

Panduan setup environment lokal di komputer pengembang:

### 1. Clone Repository & Install Dependency

```bash
git clone git@github.com:farhnsndlr/guestbook-v2.git
cd guestbook-v2
composer install
npm install
```

### 2. Konfigurasi Environment & Key

```bash
cp .env.example .env
php artisan key:generate
```

### 3. Setup Database Lokal (SQLite)

> **Penting**: Gunakan database lokal mandiri. Dilarang mengarahkan `.env` lokal ke database staging atau production.

```bash
touch database/database.sqlite
```

Pengaturan koneksi di `.env`:

```env
DB_CONNECTION=sqlite
QUEUE_CONNECTION=database
MAIL_MAILER=log
GOOGLE_CALENDAR_ENABLED=false
```

### 4. Jalankan Migration & Seeder Development

```bash
php artisan migrate --seed
```

> **Akun Demo Development**:
> Seeder development (`DevelopmentSeeder`) otomatis aktif saat `APP_ENV=local` dan hanya ditujukan untuk keperluan development/testing:
>
> - **Administrator**: `admin@ditdaya.kemdiktisaintek.go.id` / `admin123`
> - **Front Office**: `frontoffice@ditdaya.kemdiktisaintek.go.id` / `frontoffice123`
> - **Pegawai (PIC)**: `pegawai1@ditdaya.kemdiktisaintek.go.id` / `pegawai123` (s.d. `pegawai8`)
> - **Sekretariat Pimpinan (SEKPRI)**: `pegawai7@ditdaya.kemdiktisaintek.go.id` / `pegawai123`
> - **Pengunjung Terdaftar**: `pengunjung@ditdaya.kemdiktisaintek.go.id` / `pengunjung123`

### 5. Siapkan Storage Link & Build Aset

```bash
php artisan storage:link
npm run build
```

### 6. Menjalankan Aplikasi Lokal

Jalankan service berikut di jendela terminal terpisah:

- **Terminal 1 (Backend)**: `php artisan serve` (akses via `http://localhost:8000`)
- **Terminal 2 (Frontend HMR)**: `npm run dev`
- **Terminal 3 (Queue Worker)**: `php artisan queue:work` (memproses job notifikasi & background outbox)
- **Terminal 4 (Scheduler - Opsional)**: `php artisan schedule:work`

---

## Production Deployment

Instruksi deployment aman pada server staging atau production:

### 1. Konfigurasi Environment & Credential

- Pastikan `APP_ENV=production` dan `APP_DEBUG=false`.
- Konfigurasikan kredensial database MySQL yang aman pada `.env`.
- Tentukan kredensial akun administrator awal melalui environment variables:
    ```env
    INITIAL_ADMIN_EMAIL="admin@instansi.go.id"
    INITIAL_ADMIN_NAME="Administrator Sistem"
    INITIAL_ADMIN_PASSWORD="KATA_SANDI_ACAK_YANG_KUAT"
    ```
- **Keamanan**: Jangan menyimpan berkas `.env` server di repository atau mengekspos token OAuth/kredensial ke publik.

### 2. Backup Database Sebelum Deployment

Selalu buat backup database sebelum memperbarui aplikasi:

```bash
mysqldump -h 127.0.0.1 -u guestbook_user -p --single-transaction --quick guestbook > /path/to/backup/staging_guestbook_$(date +%Y%m%d_%H%M%S).sql
```

### 3. Update Kode & Install Dependency

```bash
git fetch origin main && git merge --ff-only origin/main
composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

### 4. Menjalankan Migration & Seeder Awal

Jalankan migrasi hanya melalui prosedur yang disetujui:

```bash
php artisan migrate --force
```

> **Kebijakan Seeder di Production**:
>
> - **DILARANG KERAS menjalankan `migrate:fresh` atau `migrate:fresh --seed` di production**, karena akan menghapus seluruh data operasional riil.
> - `DatabaseSeeder` memiliki pengaman internal: saat `APP_ENV=production`, ia **hanya mengeksekusi `ProductionSeeder`**.
> - `ProductionSeeder` murni membuat data master dasar (Roles, Permissions, Struktur Unit Kerja/Tim, Layanan Resmi Ditdaya, Data Jabatan) serta memverifikasi akun administrator awal. Seeder ini **bebas dari akun demo pegawai, dummy visit, dummy appointment, maupun data pengunjung palsu**.
> - Untuk inisialisasi data awal pada database baru production:
>     ```bash
>     php artisan db:seed --class=ProductionSeeder --force
>     ```

### 5. Optimasi Cache & Background Services

```bash
php artisan optimize:clear
php artisan optimize
```

Restart worker proses supervisor:

```bash
sudo supervisorctl restart guestbook-worker:
```

Pastikan cron scheduler terdaftar (`crontab -e`):

```text
* * * * * cd /var/www/guestbook-v2 && php artisan schedule:run >> /dev/null 2>&1
```

---

## Upload File Configuration

Aplikasi mewajibkan upload berkas surat tugas (_assignment letter_) berupa dokumen PDF berukuran hingga **10 MB** (`max:10240` KB di validasi Laravel). Agar web server dan PHP tidak menolak request upload berkas 10 MB, konfigurasi runtime harus disesuaikan.

### 1. Konfigurasi PHP (`php.ini`)

Sesuaikan direktif berikut pada `php.ini` runtime Anda (misal `/etc/php/8.5/fpm/php.ini` atau `/etc/php/8.3/fpm/php.ini`):

```ini
upload_max_filesize = 10M
post_max_size = 12M
```

- **`upload_max_filesize = 10M`**: Batas ukuran maksimum untuk satu file yang diunggah.
- **`post_max_size = 12M`**: Batas total payload HTTP POST. Nilai ini **harus lebih besar** daripada `upload_max_filesize` untuk memperhitungkan form data lain, token CSRF, dan header request (overhead). Jika mengunggah beberapa file sekaligus, sesuaikan nilai ini dengan akumulasi ukuran seluruh berkas.
- **`memory_limit`**: Bukan batas upload langsung. Nilai default (misal `128M`) sudah mencukupi dan tidak perlu dinaikkan hanya untuk mendukung upload 10 MB.
- **Validasi Laravel**: Form request aplikasi (`StoreAppointmentRequest`, `StoreVisitRequest`, `StorePublicGuestbookRequest`) menggunakan aturan validasi `'letter' => ['required', 'file', 'mimes:pdf', 'max:10240']`. Batas 10240 KB tepat setara dengan 10 MiB.

### 2. Pemeriksaan Konfigurasi PHP CLI vs FPM

Pemeriksaan konfigurasi via CLI:

```bash
php --ini
php -i | grep -E 'upload_max_filesize|post_max_size|memory_limit'
```

> **Catatan**: Konfigurasi CLI (`/etc/php/X.Y/cli/php.ini`) dapat berbeda dari konfigurasi web server PHP-FPM (`/etc/php/X.Y/fpm/php.ini`). Pastikan Anda menyunting file konfigurasi FPM yang aktif melayani request HTTP.

### 3. Konfigurasi Nginx (Reverse Proxy)

Jika menggunakan Nginx di depan PHP-FPM, pastikan blok `http`, `server`, atau `location` mengizinkan payload request setara atau lebih besar dari `post_max_size`:

```nginx
client_max_body_size 12M;
```

### 4. Menerapkan Perubahan

Setelah mengubah file konfigurasi PHP-FPM atau Nginx, restart/reload service terkait:

```bash
# Contoh pada sistem Ubuntu/Debian:
sudo systemctl reload php8.5-fpm   # Sesuaikan versi PHP
sudo systemctl reload nginx
```

---

## Testing

Perintah pengujian dan pemeriksaan kualitas resmi dari `composer.json` dan `package.json`:

```bash
# Menjalankan seluruh test suite PHP (Pest / PHPUnit)
php -d memory_limit=1G vendor/bin/pest --compact

# Menjalankan berkas tes spesifik
php -d memory_limit=1G vendor/bin/pest --compact tests/Feature/ServiceOwnershipDispositionFlowTest.php

# Menjalankan tes unit headless frontend (Node test runner)
node --test tests/Unit/*.test.mjs

# Pemeriksaan kompilasi tipe TypeScript
npm run types:check

# Pemeriksaan linter dan formatting frontend
npm run lint:check
npm run format:check

# Pemeriksaan gaya kode PHP (Laravel Pint)
vendor/bin/pint --test --format agent
```

---

## Troubleshooting

- **`Vite manifest not found`**:
  Jalankan `npm run build` di server atau `npm run dev` pada lokal untuk mengompilasi manifest aset.
- **Upload File Ditolak / `413 Request Entity Too Large`**:
  Nginx menolak payload sebelum mencapai Laravel. Tambahkan `client_max_body_size 12M;` pada konfigurasi Nginx dan reload service Nginx.
- **Upload File Ditolak / Form Request Gagal Validasi File**:
  Pastikan `upload_max_filesize >= 10M` dan `post_max_size >= 12M` pada file `php.ini` PHP-FPM, lalu reload service PHP-FPM.
- **Database Error (`no such table` atau `Access denied`)**:
  Periksa kredensial `DB_*` pada `.env`. Pada lokal dengan SQLite, pastikan file `database/database.sqlite` telah dibuat.
- **Izin Tulis Storage (`Permission denied`)**:
  Pastikan user web server memiliki hak akses tulis:
    ```bash
    chmod -R 775 storage bootstrap/cache
    ```
- **Error Jam Istirahat saat Tes Manual (`Layanan sedang istirahat 12.00–13.00 WIB`)**:
  Aplikasi menolak pendaftaran kunjungan langsung pada jam istirahat kantor. Otomatisasi tes menggunakan helper `$this->travelTo()`. Jika menguji manual pada jam 12.00–13.00 WIB, gunakan form janji temu (_appointment_).
- **Google Calendar Error**:
  Pastikan `GOOGLE_CALENDAR_ENABLED=false` pada environment lokal atau staging non-integrasi agar antrean tidak gagal memproses panggilan API Google.
    
---

© 2026 Farhan Sultan Nadlir. All rights reserved.
