# Portal Layanan Ditdaya — Guestbook V2

Aplikasi web monolitik berbasis **Laravel 13 + Inertia.js v3 + React 19 + TypeScript + Tailwind CSS v4** untuk pengelolaan buku tamu kunjungan langsung (*walk-in*), antrean layanan, janji temu (*appointment*), unggah surat tugas PDF, disposisi petugas (*PIC*), dan korespondensi pimpinan di Direktorat Sumber Daya, Kemdiktisaintek.

---

## Daftar Isi

1. [Arsitektur & Requirements](#1-arsitektur--requirements)
2. [Local Development & Testing](#2-local-development--testing)
3. [Spesifikasi & Persiapan Server Production](#3-spesifikasi--persiapan-server-production)
4. [Setup Database & Kebijakan Seeder](#4-setup-database--kebijakan-seeder)
5. [Initial Deployment (Dari Awal Hingga Live)](#5-initial-deployment-dari-awal-hingga-live)
6. [Nginx & PHP-FPM](#6-nginx--php-fpm)
7. [Queue Worker & Scheduler](#7-queue-worker--scheduler)
8. [Google Calendar, SMTP, & SSL](#8-google-calendar-smtp--ssl)
9. [Subsequent Deployment & GitHub Workflow](#9-subsequent-deployment--github-workflow)
10. [Backup, Security, & Monitoring](#10-backup-security--monitoring)
11. [Troubleshooting & Rollback](#11-troubleshooting--rollback)
12. [Go-Live Checklist & Info untuk Konfirmasi Admin](#12-go-live-checklist--info-untuk-konfirmasi-admin)

---

## 1. Arsitektur & Requirements

| Komponen | Spesifikasi Aktual Repository | Catatan Penting |
|---|---|---|
| **Backend** | Laravel `^13.17` (`v13.23.0`), PHP `^8.3` (rekomendasi **PHP 8.4 / 8.3 FPM**) | `barryvdh/laravel-debugbar` ada di `require` — **`APP_DEBUG=false` wajib di production** |
| **Auth & RBAC** | Fortify (`2FA`, email verify, **Passkeys/WebAuthn**), Socialite Google, Spatie Permission (5 role, 57 permission) | Passkeys & OAuth mewajibkan **HTTPS** dengan `APP_URL` yang cocok |
| **Frontend** | React 19, Inertia React v3 (mode CSR), Tailwind CSS v4, Vite 8, TypeScript, Wayfinder | **`composer install` + `.env` wajib ada sebelum `npm run build`** (Wayfinder memanggil Artisan) |
| **Node.js & Package** | Node.js `^20.x` / `^22.x` LTS + **npm** `10.x+` (`package-lock.json`) | Gunakan `npm ci` di server, bukan `npm install` |
| **Database** | SQLite (lokal), **MySQL 8.0+ / MariaDB 10.6+ (production)** | Migrasi `2026_10_08_000002` memakai `CHECK` constraint (min. MySQL 8.0.16 / MariaDB 10.2.1) |
| **Queue, Cache, Session** | Default `database` (`jobs`, `cache`, `cache_locks`, `sessions`) | Set **`DB_QUEUE_RETRY_AFTER=360`** karena `ReconcileGoogleCalendarJob` punya `$timeout = 300` |
| **Storage Upload** | Disk privat `assignment-letters` (`storage/app/assignment-letters`) | PDF surat tugas hingga **10 MB** (`max:10240` KB), diunduh via otorisasi controller |
| **WebSocket / Container** | Tidak ada `Dockerfile`, `compose.yaml`, maupun `.github/workflows/` | `laravel/reverb` di `composer.json` tidak aktif dipakai — **daemon Reverb tidak dibutuhkan** |

**Ekstensi PHP Wajib:** `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd`, `intl`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `session`, `simplexml`, `tokenizer`, `xml`, `xmlreader`, `xmlwriter`, `zip`, `zlib`, `opcache`.

---

## 2. Local Development & Testing

### Setup Lokal (SQLite Mandiri)

> Jangan arahkan `.env` lokal ke database staging atau production.

```bash
git clone git@github.com:farhnsndlr/guestbook-v2.git && cd guestbook-v2
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan storage:link
npm run build
```

Pastikan di `.env` lokal: `DB_CONNECTION=sqlite`, `QUEUE_CONNECTION=database`, `MAIL_MAILER=log`, `GOOGLE_CALENDAR_ENABLED=false`. Jalankan `composer run dev` atau buka terminal terpisah untuk `php artisan serve`, `npm run dev`, `php artisan queue:work`, dan (opsional) `php artisan schedule:work`.

**Akun Demo (`DevelopmentSeeder` — hanya aktif di non-production):**
- **Administrator:** `admin@ditdaya.kemdiktisaintek.go.id` / `admin123`
- **Front Office:** `frontoffice@ditdaya.kemdiktisaintek.go.id` / `frontoffice123`
- **Pegawai (PIC):** `pegawai1`–`pegawai8@ditdaya.kemdiktisaintek.go.id` / `pegawai123` (`pegawai7` = SEKPRI)
- **Pengunjung Terdaftar:** `pengunjung@ditdaya.kemdiktisaintek.go.id` / `pengunjung123`

### Testing & Quality Check

```bash
composer run ci:check                              # Lint, format, TS, PHPStan, Pint, Pest
php -d memory_limit=1G vendor/bin/pest --compact   # Test suite PHP
node --test tests/Unit/*.test.mjs                  # Test unit headless frontend
npm run types:check && npm run lint:check && npm run format:check
vendor/bin/pint --test --format agent
```

> Saat menguji manual pada jam istirahat (`12.00–13.00 WIB`), pendaftaran kunjungan langsung (*walk-in*) ditolak sistem; gunakan form janji temu.

---

## 3. Spesifikasi & Persiapan Server Production

### Pilihan Topologi Server

Asumsi beban awal: 20–60 staf internal, 50–300 pengunjung/hari, 10–40 user konkuren (`08.00–16.00 WIB`), pertumbuhan arsip PDF surat tugas ±2–8 GB/bulan. OS direkomendasikan: **Ubuntu Server 24.04 LTS**.

| Skenario | Spesifikasi Minimum | Spesifikasi Direkomendasikan | Keterangan |
|---|---|---|---|
| **A. Single Server** *(Rekomendasi Awal)* | 2 vCPU, 4 GB RAM (+ 2 GB Swap), 60 GB SSD | 4 vCPU, 8 GB RAM (+ 2 GB Swap), 100–150 GB NVMe | Nginx, PHP-FPM, Laravel, MySQL 8.0, Supervisor, Cron dalam 1 server. Biaya & pemeliharaan paling ringkas. |
| **B. Separated App & DB Server** | **App:** 2 vCPU, 4 GB RAM, 50 GB SSD<br>**DB:** 2 vCPU, 4 GB RAM, 60 GB SSD | **App:** 4 vCPU, 8 GB RAM, 100 GB NVMe<br>**DB:** 4 vCPU, 8–16 GB RAM, 120 GB NVMe | Isolasi DB di jaringan privat & keamanan lebih tinggi. Jika suatu saat App Server > 1 node, `assignment-letters` wajib dipindah ke S3/NFS dan queue/cache ke Redis. |

*Redis:* Opsional di Skenario A (`database` driver sudah cukup); disarankan di Skenario B atau saat trafik meningkat.  
*Backup Eksternal:* Wajib tersedia di luar server utama (NAS/S3/server backup, kapasitas ≥ 100–200 GB).

### Persiapan Server Kosong (Ubuntu 24.04 LTS)

Jalankan langkah berikut dari home directory (`~`) dengan user berakses `sudo`:

1. **Update sistem & utilitas dasar:**
   ```bash
   sudo apt update && sudo apt upgrade -y
   sudo apt install -y software-properties-common curl git unzip zip acl ca-certificates gnupg
   ```
2. **Install PHP 8.4 + FPM + ekstensi wajib:**
   ```bash
   sudo add-apt-repository ppa:ondrej/php -y && sudo apt update
   sudo apt install -y php8.4-fpm php8.4-cli php8.4-common php8.4-mysql php8.4-mbstring \
     php8.4-xml php8.4-curl php8.4-zip php8.4-gd php8.4-bcmath php8.4-intl php8.4-opcache php8.4-sqlite3
   ```
3. **Install Composer 2 & Node.js 22 LTS:**
   ```bash
   curl -sS https://getcomposer.org/installer | sudo php -- --install-dir=/usr/local/bin --filename=composer
   curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt install -y nodejs
   ```
4. **Install MySQL 8.0, Nginx, Supervisor, Certbot, & (opsional) Redis:**
   ```bash
   # Untuk Skenario A (di Skenario B, mysql-server hanya di server DB; App Server cukup mysql-client):
   sudo apt install -y mysql-server nginx supervisor certbot python3-certbot-nginx
   sudo mysql_secure_installation
   # Opsional jika memakai Redis:
   sudo apt install -y redis-server php8.4-redis && sudo systemctl enable --now redis-server
   ```
5. **Konfigurasi Firewall (UFW):** *(Pastikan SSH diizinkan sebelum `ufw enable`!)*
   ```bash
   sudo ufw default deny incoming && sudo ufw default allow outgoing
   sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full'
   sudo ufw enable && sudo ufw status verbose
   ```
   Pastikan port `3306` (dan `6379`) **tidak** dibuka ke publik. Pada Skenario A, pastikan `bind-address = 127.0.0.1` di `/etc/mysql/mysql.conf.d/mysqld.cnf`.
6. **Pastikan DNS domain production** (`dig +short A <DOMAIN_PRODUCTION>`) sudah mengarah ke IP publik App Server.
7. **Buat user `deploy` & direktori aplikasi:**
   ```bash
   sudo adduser --disabled-password --gecos "" deploy
   sudo usermod -aG www-data deploy
   sudo mkdir -p /home/deploy/.ssh /var/www/guestbook-v2
   # Tambahkan SSH public key deploy ke /home/deploy/.ssh/authorized_keys
   sudo chmod 700 /home/deploy/.ssh && sudo chmod 600 /home/deploy/.ssh/authorized_keys
   sudo chown -R deploy:deploy /home/deploy/.ssh
   sudo chown -R deploy:www-data /var/www/guestbook-v2 && sudo chmod 755 /var/www/guestbook-v2
   ```

---

## 4. Setup Database & Kebijakan Seeder

### Membuat Database & User Minimum Privilege

```sql
-- Jalankan via: sudo mysql -u root -p
-- Ganti 'localhost' dengan IP privat App Server jika memakai Skenario B
CREATE DATABASE guestbook_prod CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'guestbook_app'@'localhost' IDENTIFIED BY '<PASSWORD_DB_ACAK_MIN_24_KARAKTER>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, INDEX, ALTER, REFERENCES, LOCK TABLES
  ON guestbook_prod.* TO 'guestbook_app'@'localhost';
FLUSH PRIVILEGES;
```

### Aturan Penting Migrasi & Seeder (Hasil Audit 66 Migrasi / 42 Tabel)

- **Larangan Mutlak:** Jangan pernah menjalankan `migrate:fresh`, `migrate:reset`, `db:wipe`, `DevelopmentSeeder`, `DemoDataSeeder`, `StaffSeeder`, `VisitorSeeder`, `AppointmentSeeder`, `VisitSeeder`, atau `FeedbackSeeder` di production. (`AppServiceProvider` juga memblokir perintah destruktif saat `APP_ENV=production`.)
- **Initial Deployment:** Jalankan **hanya** `php artisan db:seed --class=ProductionSeeder --force` untuk mengisi Role, Permission, Jabatan, 6 Tim Kerja (`SEKPRI`, `KOMPETENSI`, `KARIER`, `KUALIFIKASI`, `SARPRAS`, `TMPT`), 9 Layanan Ditdaya (`UJI-KOMPETENSI`, ..., `KORESPONDENSI-PIMPINAN`), dan 1 akun Administrator awal.
- **Perangkap `ProductionSeeder` vs `config:cache`:** `ProductionSeeder` membaca `env('INITIAL_ADMIN_PASSWORD', 'admin123')` secara langsung. **Selalu isi `INITIAL_ADMIN_*` di `.env` dan jalankan `ProductionSeeder` SEBELUM `php artisan optimize`/`config:cache`** agar admin tidak memakai password fallback `'admin123'`.
- **Subsequent Deployment:** Jangan jalankan `ProductionSeeder` lagi setelah go-live karena `TeamSeeder` & `ServiceSeeder` memakai `updateOrCreate` (`is_active => true`) yang dapat menimpa editan admin di UI. Gunakan `php artisan rbac:sync` hanya jika ada perubahan Role/Permission.
- **Rollback Migrasi:** Migrasi `2026_10_12_000002` dan `2026_10_19_032420` memiliki metode `down()` kosong, sehingga **backup `mysqldump` wajib dilakukan sebelum `php artisan migrate --force`**.

---

## 5. Initial Deployment (Dari Awal Hingga Live)

Jalankan sebagai user `deploy` di `/var/www/guestbook-v2` (kecuali perintah `sudo`):

1. **Clone & checkout branch `main`:**
   ```bash
   git clone git@github.com:farhnsndlr/guestbook-v2.git /var/www/guestbook-v2
   cd /var/www/guestbook-v2
   git checkout main
   ```
2. **Install dependency PHP & Node:**
   ```bash
   composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
   npm ci
   ```
3. **Buat `.env` production (`chmod 640 .env`):**
   ```env
   APP_NAME="Portal Layanan Ditdaya"
   APP_ENV=production
   APP_KEY=
   APP_DEBUG=false
   APP_URL=https://<DOMAIN_PRODUCTION>
   APP_LOCALE=id
   APP_FALLBACK_LOCALE=en
   APP_MAINTENANCE_DRIVER=file
   BCRYPT_ROUNDS=12

   LOG_CHANNEL=daily
   LOG_DAILY_DAYS=30
   LOG_LEVEL=warning

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=guestbook_prod
   DB_USERNAME=guestbook_app
   DB_PASSWORD="<PASSWORD_DB_PRODUCTION>"

   SESSION_DRIVER=database
   SESSION_LIFETIME=120
   SESSION_ENCRYPT=true
   SESSION_SECURE_COOKIE=true
   SESSION_HTTP_ONLY=true
   SESSION_SAME_SITE=lax

   BROADCAST_CONNECTION=log
   FILESYSTEM_DISK=local
   QUEUE_CONNECTION=database
   DB_QUEUE_RETRY_AFTER=360
   CACHE_STORE=database

   MAIL_MAILER=smtp
   MAIL_SCHEME=tls
   MAIL_HOST=<SMTP_HOST>
   MAIL_PORT=587
   MAIL_USERNAME="<SMTP_USERNAME>"
   MAIL_PASSWORD="<SMTP_PASSWORD>"
   MAIL_FROM_ADDRESS="<EMAIL_PENGIRIM_RESMI>"
   MAIL_FROM_NAME="${APP_NAME}"

   GOOGLE_CLIENT_ID="<GOOGLE_LOGIN_CLIENT_ID_PROD>"
   GOOGLE_CLIENT_SECRET="<GOOGLE_LOGIN_CLIENT_SECRET_PROD>"
   GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"

   GOOGLE_CALENDAR_ENABLED=true
   GOOGLE_CALENDAR_CLIENT_ID="<GOOGLE_CALENDAR_CLIENT_ID_PROD>"
   GOOGLE_CALENDAR_CLIENT_SECRET="<GOOGLE_CALENDAR_CLIENT_SECRET_PROD>"
   GOOGLE_CALENDAR_ORGANIZER_EMAIL="<EMAIL_ORGANIZER_KALENDER_PROD>"
   GOOGLE_CALENDAR_ID="<CALENDAR_ID_PROD>"
   GOOGLE_CALENDAR_TIMEZONE=Asia/Jakarta
   GOOGLE_CALENDAR_LOCATION="Gedung D Lantai 5, Jalan Jenderal Sudirman Pintu Satu, Senayan, Jakarta Pusat 10270"
   GOOGLE_CALENDAR_EVENT_ID_NAMESPACE="guestbook_prod_v1"

   INITIAL_ADMIN_EMAIL="<EMAIL_ADMIN_AWAL>"
   INITIAL_ADMIN_NAME="Administrator Ditdaya"
   INITIAL_ADMIN_PASSWORD="<PASSWORD_ADMIN_ACAK_KUAT>"

   VITE_APP_NAME="${APP_NAME}"
   ```
4. **Generate `APP_KEY` & build aset production:**
   ```bash
   php artisan key:generate --force
   npm run build
   ```
   > **Peringatan `APP_KEY`:** Jangan pernah mengganti `APP_KEY` setelah aplikasi berjalan. Selain memutus session, token Google Calendar pada `google_calendar_connections` terenkripsi dengan kunci ini. Simpan salinannya di vault/password manager.
5. **Jalankan migrasi, seeder awal (SEBELUM `optimize`), & storage link:**
   ```bash
   php artisan migrate --force
   php artisan db:seed --class=ProductionSeeder --force
   php artisan storage:link
   mkdir -p storage/app/assignment-letters
   ```
   *(Setelah verifikasi login admin awal dan mengganti passwordnya, hapus baris `INITIAL_ADMIN_PASSWORD` dari `.env`.)*
6. **Set ownership & permission aman (tanpa `chmod 777`) lalu jalankan `optimize`:**
   ```bash
   sudo chown -R deploy:www-data /var/www/guestbook-v2
   sudo find /var/www/guestbook-v2 -type d -exec chmod 755 {} \;
   sudo find /var/www/guestbook-v2 -type f -exec chmod 644 {} \;
   sudo chmod -R 775 /var/www/guestbook-v2/storage /var/www/guestbook-v2/bootstrap/cache
   sudo chmod 640 /var/www/guestbook-v2/.env
   php artisan optimize
   ```
7. **Terapkan Nginx, PHP-FPM, Supervisor Worker, Cron Scheduler, & SSL** (lihat Bagian 6–8), lalu verifikasi `curl -I https://<DOMAIN_PRODUCTION>/up` mengembalikan `200`.

---

## 6. Nginx & PHP-FPM

### Konfigurasi Nginx (`/etc/nginx/sites-available/guestbook-v2.conf`)

Document root **wajib** ke `/var/www/guestbook-v2/public`, `client_max_body_size 12M;` (mendukung PDF 10 MB + overhead), dan tetap meneruskan `.well-known/` untuk Certbot dan `.well-known/passkey-endpoints`:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name <DOMAIN_PRODUCTION>;

    root /var/www/guestbook-v2/public;
    index index.php index.html;

    server_tokens off;
    charset utf-8;
    client_max_body_size 12M;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

    access_log /var/log/nginx/guestbook-v2-access.log;
    error_log /var/log/nginx/guestbook-v2-error.log warn;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location /build/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        access_log off;
        try_files $uri =404;
    }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
        fastcgi_read_timeout 120;
    }

    location ~ ^/\.well-known/ { try_files $uri $uri/ /index.php?$query_string; }
    location ~ /\.(?!well-known).* { deny all; access_log off; log_not_found off; }
}
```

Aktifkan:
```bash
sudo ln -sf /etc/nginx/sites-available/guestbook-v2.conf /etc/nginx/sites-enabled/guestbook-v2.conf
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

### Konfigurasi PHP-FPM (`/etc/php/8.4/fpm/php.ini` & `pool.d/www.conf`)

> Pastikan yang diedit adalah `fpm/php.ini`, bukan hanya `cli/php.ini`.

- **`/etc/php/8.4/fpm/php.ini`:**
  ```ini
  expose_php = Off
  max_execution_time = 120
  memory_limit = 256M
  upload_max_filesize = 10M
  post_max_size = 12M
  date.timezone = UTC

  opcache.enable=1
  opcache.memory_consumption=192
  opcache.interned_strings_buffer=16
  opcache.max_accelerated_files=20000
  opcache.validate_timestamps=0
  opcache.save_comments=1
  ```
- **`/etc/php/8.4/fpm/pool.d/www.conf`:** set `pm = dynamic`, `pm.max_children = 20` (RAM 4 GB; atau `40` untuk RAM 8 GB / DB terpisah), `pm.start_servers = 4`, `pm.min_spare_servers = 2`, `pm.max_spare_servers = 8`, `pm.max_requests = 500`.
- **Terapkan:** `sudo php-fpm8.4 -t && sudo systemctl restart php8.4-fpm` *(Wajib reload PHP-FPM tiap deploy karena `validate_timestamps=0`)*.

---

## 7. Queue Worker & Scheduler

### Queue Worker (Supervisor — `/etc/supervisor/conf.d/guestbook-worker.conf`)

Job yang diproses: `ProcessGoogleCalendarOutboxJob` (`$timeout = 60`, klaim atomik + backoff retry max 5 kali) dan `ReconcileGoogleCalendarJob` (`$timeout = 300`). Notifikasi email (`NotificationService`, `AppointmentReminderService`) berjalan sinkron dengan `try/catch` agar kegagalan SMTP tidak memicu HTTP 500.

```ini
[program:guestbook-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/guestbook-v2/artisan queue:work database --sleep=3 --tries=3 --max-time=3600 --timeout=320
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/www/guestbook-v2/storage/logs/worker.log
stdout_logfile_maxbytes=10MB
stdout_logfile_backups=5
stopwaitsecs=330
```

```bash
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl start guestbook-worker:*
sudo supervisorctl status                  # Cek status (stop/restart juga via supervisorctl)
php artisan queue:failed                   # Cek failed jobs; retry via: php artisan queue:retry all
```

### Scheduler (Cron pada user `www-data`)

```bash
sudo crontab -u www-data -e
# Tambahkan:
* * * * * cd /var/www/guestbook-v2 && /usr/bin/php artisan schedule:run >> /var/www/guestbook-v2/storage/logs/scheduler.log 2>&1
```

Jadwal aktif (`routes/console.php`): `appointments:send-reminders` (`dailyAt('08:00')`), `ProcessGoogleCalendarOutboxJob` (`everyMinute()`), dan `ReconcileGoogleCalendarJob` (`hourly()`).  
*Catatan:* `config/app.php` menggunakan `'timezone' => 'UTC'`, sehingga reminder `08:00` dieksekusi pukul `08:00 UTC` (`15:00 WIB`). Verifikasi via `sudo -u www-data php artisan schedule:list`.

---

## 8. Google Calendar, SMTP, & SSL

### Google OAuth Login & Google Calendar
- **API & Consent Screen:** Aktifkan **Google Calendar API** di Google Cloud Console project production dan set OAuth Consent Screen ke status **In Production** (status *Testing* membuat refresh token mati tiap 7 hari).
- **Redirect URI Wajib:** `https://<DOMAIN_PRODUCTION>/auth/google/callback` (Socialite Login) dan `https://<DOMAIN_PRODUCTION>/settings/google-calendar/callback` (Calendar Integration).
- **Isolasi Staging vs Production:** Gunakan OAuth Client, akun `GOOGLE_CALENDAR_ORGANIZER_EMAIL`, `GOOGLE_CALENDAR_ID`, dan `GOOGLE_CALENDAR_EVENT_ID_NAMESPACE` tersendiri (jangan menyalin token atau baris DB `google_calendar_connections` dari staging).
- **Aktivasi:** Login sebagai Administrator (memiliki permission `google-calendar.manage`) ke `/settings/google-calendar` -> klik **Hubungkan Google Calendar** memakai akun organizer persis sesuai `.env` -> pastikan status **Terhubung** (`connected`).
- **Catatan Attendee:** Layanan `KORESPONDENSI-PIMPINAN` mengundang pengunjung, PIC SEKPRI aktif, dan email direktur; layanan reguler saat ini hanya mengundang PIC yang ditugaskan.

### SMTP & Pengujian Email
Pastikan port `587` (`tls`) atau `465` (`smtps`) terbuka keluar dan domain `MAIL_FROM_ADDRESS` sesuai SPF/DKIM/DMARC:
```bash
openssl s_client -starttls smtp -connect <SMTP_HOST>:587 -servername <SMTP_HOST> </dev/null
cd /var/www/guestbook-v2 && php artisan tinker --execute 'Illuminate\Support\Facades\Mail::raw("Uji SMTP Production.", fn ($m) => $m->to("<EMAIL_ADMIN_PENGUJI>")->subject("Test SMTP Guestbook V2"));'
```

### SSL & Domain (Certbot)
```bash
sudo certbot --nginx -d <DOMAIN_PRODUCTION> --non-interactive --agree-tos -m <EMAIL_ADMIN_SSL> --redirect
sudo certbot renew --dry-run
```
*Catatan:* `bootstrap/app.php` tidak mengonfigurasi `$middleware->trustProxies(...)`; jika memakai Load Balancer/Cloudflare di depan server, pastikan terminasi SSL/header proxy dikonfirmasi terlebih dahulu.

---

## 9. Subsequent Deployment & GitHub Workflow

### Workflow Branch & Deployment yang Direkomendasikan
- **Alur Branch:** `feature/*` -> PR + Review + `composer run ci:check` -> `develop` (staging) -> PR + Review + Approval -> `main` (production, aktifkan *Branch Protection*).
- **Mekanisme Deploy:** Saat ini direkomendasikan **CI Check di GitHub Actions pada PR + Deployment Terkendali via SSH** (sampai kebijakan firewall/IP whitelist untuk runner CI ke server production disetujui admin jaringan).

### Urutan Update Production (Di `/var/www/guestbook-v2`)

```bash
php artisan down --retry=60 --refresh=15

# 1. WAJIB backup DB sebelum pull/migrasi
mysqldump --defaults-extra-file=/root/.my.cnf --single-transaction --quick --routines --triggers guestbook_prod \
  | gzip > /var/backups/guestbook/pre-deploy/guestbook_prod_$(date +%Y%m%d_%H%M%S).sql.gz

# 2. Update kode & build aset
git fetch origin main && git checkout main && git merge --ff-only origin/main
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
npm ci && npm run build

# 3. Migrasi & optimasi (tambahkan `php artisan rbac:sync` HANYA jika role/permission berubah)
php artisan migrate:status
php artisan migrate --force
sudo chown -R deploy:www-data public/build vendor
php artisan optimize:clear && php artisan optimize

# 4. Reload PHP-FPM & restart worker
sudo systemctl reload php8.4-fpm
php artisan queue:restart
sudo supervisorctl restart guestbook-worker:*

# 5. Aktifkan kembali & smoke test
php artisan up
curl -fsS -o /dev/null -w "%{http_code}\n" https://<DOMAIN_PRODUCTION>/up
```

---

## 10. Backup, Security, & Monitoring

### Backup Otomatis Harian (`/usr/local/bin/backup-guestbook.sh`)
Backup wajib mencakup: **database `guestbook_prod`**, folder **`storage/app/assignment-letters` & `public`**, serta **`.env`, config Nginx, dan config Supervisor**. Simpan kredensial MySQL di `/root/.my.cnf` (`chmod 600`), simpan arsip di `/var/backups/guestbook` dengan retensi lokal 14 hari, jalankan harian via cron root (`30 18 * * *` = 01:30 WIB), dan **wajib salin otomatis ke storage offsite/NAS** (lakukan *restore test* berkala ke DB uji terpisah).

### Security Hardening Inti
- **SSH (`/etc/ssh/sshd_config.d/99-hardening.conf`):** `PermitRootLogin no`, `PasswordAuthentication no`, `PubkeyAuthentication yes` (uji login key sebelum menutup sesi root).
- **Fail2ban & Unattended Upgrades:** `sudo apt install -y fail2ban unattended-upgrades`.
- **Log Rotation (`/etc/logrotate.d/guestbook-v2`):** Rotasi harian 30 hari dengan `create 0640 www-data www-data` untuk `/var/www/guestbook-v2/storage/logs/*.log`.
- **Pembaruan Dependency:** Jalankan `composer audit` / `npm audit --omit=dev` di staging/CI sebelum merge ke `main` (jangan jalankan `composer update` di server production).

### Monitoring Harian
- **Server & Healthcheck:** `df -h`, `free -h`, `curl -fsS https://<DOMAIN_PRODUCTION>/up`.
- **Log & Worker:** `sudo supervisorctl status`, `tail -n 50 storage/logs/worker.log`, `tail -n 100 storage/logs/laravel-$(date +%Y-%m-%d).log`, `sudo tail -n 50 /var/log/nginx/guestbook-v2-error.log`.
- **SMTP Failure Check:** `grep -iE "mail notification failed|reminder mail failed" storage/logs/laravel-*.log`.
- **Google Calendar & Queue Check:**
  ```sql
  SELECT status, google_email, error_code, token_expires_at FROM google_calendar_connections;
  SELECT status, COUNT(*) AS total FROM google_calendar_outbox_items GROUP BY status;
  SELECT COUNT(*) AS failed_jobs FROM failed_jobs;
  ```

---

## 11. Troubleshooting & Rollback

### Troubleshooting Cepat

| Gejala / Error | Cek Log / Perintah Diagnosis | Solusi Utama |
|---|---|---|
| **HTTP 500** | `tail -n 100 storage/logs/laravel-$(date +%Y-%m-%d).log` | Cek `.env`, `APP_KEY`, migrasi tertunda, lalu `php artisan optimize:clear && php artisan optimize`. |
| **HTTP 502 Bad Gateway** | `sudo systemctl status php8.4-fpm`, `ls -la /run/php/php8.4-fpm.sock` | PHP-FPM mati atau socket Nginx tidak cocok; restart PHP-FPM / samakan path socket. |
| **HTTP 403 Forbidden** | `sudo tail -n 30 /var/log/nginx/guestbook-v2-error.log` | Pastikan Nginx `root` ke `/public` atau cek role user (`php artisan rbac:sync`). |
| **HTTP 413 Payload Too Large** | `sudo nginx -T \| grep client_max_body_size`, `php -i \| grep post_max_size` | Set Nginx `client_max_body_size 12M;` dan FPM `upload_max_filesize=10M` / `post_max_size=12M`. |
| **DB Connection Refused** | `sudo systemctl status mysql`, `ss -tlnp \| grep 3306` | Cek service MySQL, kredensial `.env`, firewall DB, lalu `php artisan config:clear`. |
| **Storage Permission Denied** | `ls -ld storage storage/logs storage/app/assignment-letters` | `sudo chown -R deploy:www-data storage bootstrap/cache && sudo chmod -R 775 storage bootstrap/cache`. |
| **Vite Manifest Not Found** | `ls -la public/build/manifest.json public/hot` | Hapus `public/hot` jika ada, lalu `npm ci && npm run build`. |
| **Queue Tidak Berjalan** | `sudo supervisorctl status`, `tail -n 50 storage/logs/worker.log` | `sudo supervisorctl restart guestbook-worker:*` dan cek `php artisan queue:failed`. |
| **Email Tidak Terkirim** | `grep -i "mail" storage/logs/laravel-*.log` | Pastikan `MAIL_MAILER=smtp`, port 587/465 terbuka, kredensial & SPF/DKIM benar. |
| **Google Calendar Tidak Sync / `invalid_grant`** | `SELECT status, error_code FROM google_calendar_connections;` | Pastikan `GOOGLE_CALENDAR_ENABLED=true`, cron jalan, Consent Screen = *In Production*, `APP_KEY` tidak berubah, lalu hubungkan ulang di `/settings/google-calendar`. |
| **Cron Tidak Jalan** | `sudo crontab -u www-data -l`, `grep CRON /var/log/syslog \| tail -n 20` | Pastikan cron di user `www-data` memakai `/usr/bin/php` dan `systemctl status cron` aktif. |
| **Migration Gagal / Disk Penuh** | `php artisan migrate:status`, `df -h` | Jangan paksa ulang migrasi gagal — rollback & restore backup pra-deploy; bersihkan log/backup lokal bila disk penuh. |

### Prosedur Rollback Aman

> Jangan mengandalkan `php artisan migrate:rollback` jika rilis mengandung migrasi baru (beberapa migrasi memiliki `down()` kosong). Selalu gunakan dump pra-deployment.

```bash
cd /var/www/guestbook-v2
php artisan down --retry=60
sudo supervisorctl stop guestbook-worker:*

# Kembalikan kode & aset ke commit stabil sebelumnya
git checkout <COMMIT_HASH_ATAU_TAG_SEBELUMNYA>
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
npm ci && npm run build

# Restore database jika ada migrasi pada rilis yang gagal
zcat /var/backups/guestbook/pre-deploy/guestbook_prod_<TIMESTAMP>.sql.gz \
  | mysql --defaults-extra-file=/root/.my.cnf guestbook_prod

sudo chown -R deploy:www-data public/build vendor
php artisan optimize:clear && php artisan optimize
sudo systemctl reload php8.4-fpm
sudo supervisorctl start guestbook-worker:*
php artisan up
```

---

## 12. Go-Live Checklist & Info untuk Konfirmasi Admin

### Production Go-Live Checklist
- [ ] Ubuntu 24.04 LTS ter-update, UFW aktif (`22`, `80`, `443`), SSH key-only (`PermitRootLogin no`), Fail2ban aktif.
- [ ] Domain + SSL HTTPS aktif + `certbot renew --dry-run` sukses.
- [ ] `.env` production valid (`APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `DB_QUEUE_RETRY_AFTER=360`), `APP_KEY` dicadangkan di vault.
- [ ] `migrate --force` selesai & `ProductionSeeder` dijalankan **sebelum** `php artisan optimize`; password Admin awal sudah diganti + 2FA/Passkey aktif.
- [ ] Nginx (`root .../public`, `client_max_body_size 12M`) & PHP-FPM (`10M`/`12M`, OPcache) aktif; permission `.env` `640`, `storage` `775`.
- [ ] Supervisor `guestbook-worker` `RUNNING` dan cron `schedule:run` aktif pada user `www-data`.
- [ ] Google OAuth Login, Google Calendar (`connected`, *In Production*, namespace prod unik), SMTP, dan backup offsite teruji.
- [ ] Smoke test akhir lolos: akses publik, upload PDF ≤ 10 MB, login Google/Passkey, buat janji temu + sync kalender, unduh surat tugas PDF.

### Hal yang Perlu Dikonfirmasi dengan Administrator Server
1. Pemilihan topologi **Skenario A vs Skenario B**, IP server, dan ada/tidaknya Load Balancer/Cloudflare di depan Nginx (`trustProxies` di `bootstrap/app.php`).
2. Domain/subdomain final production dan jenis sertifikat SSL (Let's Encrypt vs sertifikat instansi).
3. Kredensial & host SMTP production (`MAIL_HOST`, `MAIL_PORT`, `MAIL_FROM_ADDRESS` yang lolos SPF/DKIM/DMARC).
4. Kredensial Google Cloud production (OAuth Login, OAuth Calendar, `GOOGLE_CALENDAR_ORGANIZER_EMAIL`, `GOOGLE_CALENDAR_ID`).
5. SSH public key tim deployment, policy akses SSH/VPN, dan pembukaan port outbound `587`/`465` serta `443` ke Google API.
6. Lokasi backup offsite/NAS, kebijakan retensi instansi, email `INITIAL_ADMIN_EMAIL`, dan konfirmasi jadwal reminder `08:00 UTC` (`15:00 WIB`).

---

© 2026 Farhan Sultan Nadlir. All rights reserved.
