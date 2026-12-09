# Panduan Deployment Production — Library Management System

Dokumen ini berisi prosedur deployment aplikasi **Library Management System** (Laravel 12 + Blade + Vite + MySQL) untuk environment production. Langkah-langkah dipisahkan antara **Wajib** dan **Opsional** agar dapat disesuaikan dengan kemampuan hosting (VPS maupun shared hosting tanpa SSH/Supervisor/Redis).

---

## 1. Persyaratan PHP dan Extension (Wajib)

- **PHP**: versi `^8.2` (sesuai `composer.json`)
- **Ekstensi PHP yang wajib aktif**:
  - `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `pdo`, `pdo_mysql`, `session`, `tokenizer`, `xml`
  - `gd` atau `imagick` (diperlukan oleh `endroid/qr-code` untuk menghasilkan QR Code PNG kartu anggota dan pemrosesan upload gambar cover)
- **Database**: MySQL 8.0+ / MariaDB 10.6+
- **Node.js & NPM**: hanya diperlukan saat build aset frontend (`npm run build`), boleh dilakukan di mesin lokal sebelum upload jika server tidak memiliki Node.js.

---

## 2. Instalasi Composer & Build Aset (Wajib)

1. Install dependency PHP khusus production:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
2. Build aset Tailwind CSS v4 & Alpine.js via Vite (di server atau di lokal lalu unggah folder `public/build/`):
   ```bash
   npm ci
   npm run build
   ```

---

## 3. Konfigurasi `.env` (Wajib)

Salin `.env.example` menjadi `.env` lalu sesuaikan nilai berikut untuk production:

```env
APP_NAME="Perpustakaan Kota"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://domain-anda.com

APP_LOCALE=id
APP_FALLBACK_LOCALE=id

LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nama_database_production
DB_USERNAME=user_database
DB_PASSWORD=password_kuat

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true

CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
```

> **Penting**: Jangan pernah mengaktifkan `APP_DEBUG=true` di production karena dapat membocorkan stack trace dan variabel environment. Pastikan `SESSION_SECURE_COOKIE=true` jika situs menggunakan HTTPS.

---

## 4. Generate `APP_KEY` (Wajib)

Jalankan sekali pada server (atau isi manual di `.env` jika tidak memiliki akses SSH):

```bash
php artisan key:generate --force
```

---

## 5. Konfigurasi Database & Migration (Wajib)

1. Buat database MySQL kosong pada server.
2. Jalankan seluruh migration (termasuk migration index performa):
   ```bash
   php artisan migrate --force
   ```
3. *(Opsional — untuk instalasi awal saja)* Jalankan seeder data awal (`SettingSeeder` dan akun default, lalu **segera ganti password default admin**):
   ```bash
   php artisan db:seed --force
   ```

---

## 6. Storage Symlink (Wajib)

Agar gambar cover buku yang diunggah ke `storage/app/public/covers` dapat diakses oleh browser:

```bash
php artisan storage:link
```

*(Jika menggunakan shared hosting tanpa akses SSH, buat symlink dari `public/storage` ke `../storage/app/public` melalui File Manager / script PHP sementara, lalu hapus script tersebut setelah selesai).*

---

## 7. Permission Direktori (Wajib)

Pastikan web server memiliki izin tulis pada direktori berikut (dan **tidak** mengeksekusi script di dalam `storage/`):

```bash
chmod -R 775 storage bootstrap/cache
```

Pastikan direktori `.env`, `storage/`, dan `vendor/` berada di luar document root (`public/`). Document root web server (Nginx/Apache) **wajib** diarahkan ke folder `public/`.

---

## 8. Cache Optimization (Wajib)

Jalankan perintah optimasi Laravel setelah `.env` final:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

*(Jika ada perubahan `.env` di kemudian hari, jalankan `php artisan optimize:clear` lalu ulangi caching).*

---

## 9. Queue Worker & Failed Jobs (Opsional)

Saat ini notifikasi aplikasi (`LoanStatusChanged`) menggunakan channel `database` secara synchronous sehingga tetap berfungsi meskipun hosting tidak menjalankan queue worker.

Jika di masa depan Anda mengaktifkan `ShouldQueue` (misalnya untuk pengiriman email):
- **Dengan akses VPS / Supervisor (Opsional)**:
  Jalankan worker:
  ```bash
  php artisan queue:work --tries=3 --timeout=60
  ```
- **Memantau Failed Jobs (Opsional)**:
  ```bash
  php artisan queue:failed
  php artisan queue:retry all
  ```

---

## 10. Scheduler (Opsional)

Saat ini tidak ada cron job wajib. Jika kelak menambahkan tugas terjadwal di `routes/console.php`, tambahkan satu entri cron berikut:

```cron
* * * * * cd /path-ke-project && php artisan schedule:run >> /dev/null 2>&1
```

---

## 11. Konfigurasi Trusted Proxy (Opsional — Kondisional)

Jangan menambahkan `trustProxies(at: '*')` secara membabi buta. Konfigurasi ini hanya diperlukan jika aplikasi berjalan di balik **reverse proxy / load balancer / CDN** (seperti Nginx proxy terpisah, AWS ALB, atau Cloudflare) yang menerminasi HTTPS sebelum meneruskan request HTTP ke server aplikasi.

- **Kapan dibutuhkan**: Ketika `request()->secure()` atau `SESSION_SECURE_COOKIE=true` gagal mendeteksi HTTPS karena header `X-Forwarded-Proto` / `X-Forwarded-For` belum dipercaya Laravel.
- **Konfigurasi yang disarankan** pada `bootstrap/app.php` (gunakan IP proxy spesifik, bukan `'*'`):
  ```php
  ->withMiddleware(function (Middleware $middleware): void {
      $middleware->trustProxies(at: [
          '10.0.0.10', // Ganti dengan IP internal reverse proxy / load balancer Anda
      ]);
      // ...
  })
  ```
- **Risiko mempercayai proxy tidak terpercaya (`at: '*'`)**: Jika server aplikasi dapat diakses langsung oleh klien tanpa melewati proxy, penyerang dapat memalsukan header `X-Forwarded-For` (spoofing IP untuk melewati rate limiter login `throttle:5,1`) maupun `X-Forwarded-Host` / `X-Forwarded-Proto`.

---

## 12. Prosedur Backup Database (Wajib Sebelum Deployment)

Selalu buat backup struktur dan data database MySQL **sebelum** menjalankan deployment atau migrasi baru:

1. **Simpan di lokasi aman di luar document root (`public/`)**, misalnya `/var/backups/library-management/` dengan izin akses terbatas (`chmod 700` untuk folder, `chmod 600` untuk file).
2. **Gunakan file konfigurasi kredensial terpisah atau prompt interaktif** agar password database tidak terekam di bash history (`~/.bash_history`):
   ```bash
   # Contoh menggunakan prompt interaktif (-p) dan kompresi gzip dengan timestamp
   BACKUP_FILE="/var/backups/library-management/backup_$(date +%Y%m%d_%H%M%S).sql.gz"
   mysqldump -h 127.0.0.1 -u <DB_USER> -p --single-transaction --routines --triggers <DB_NAME> | gzip > "$BACKUP_FILE"
   chmod 600 "$BACKUP_FILE"
   ```
   *(Untuk otomasi cron, gunakan `--defaults-extra-file=/path/aman/.my.cnf` berizin `chmod 600` daripada menuliskan password di command line).*
3. **Verifikasi hasil backup**:
   ```bash
   ls -lh "$BACKUP_FILE"
   gzip -t "$BACKUP_FILE"
   zcat "$BACKUP_FILE" | head -n 20
   ```
4. **Retensi & Uji Restore Berkala**: Simpan minimal 7 backup harian dan 4 backup mingguan, serta lakukan uji restore secara berkala ke database terpisah (bukan production) untuk memastikan file backup benar-benar dapat dipulihkan.

---

## 13. Prosedur Restore Database

Restore dilakukan apabila terjadi kerusakan data, kegagalan migrasi yang mengubah/menghapus data, atau insiden integritas database yang tidak dapat diperbaiki dengan cepat.

1. **Aktifkan mode maintenance** agar tidak ada transaksi baru selama restore:
   ```bash
   php artisan down
   ```
2. **Verifikasi target database dan validitas file backup** (jangan pernah melakukan restore tanpa memastikan nama database tujuan dan integritas file backup):
   ```bash
   gzip -t /var/backups/library-management/<FILE_BACKUP>.sql.gz
   ```
3. **Jalankan restore** ke database target yang sudah dikonfirmasi:
   ```bash
   zcat /var/backups/library-management/<FILE_BACKUP>.sql.gz | mysql -h 127.0.0.1 -u <DB_USER> -p <DB_NAME_TARGET>
   ```
4. **Verifikasi integritas data**: Periksa jumlah tabel, baris utama (`users`, `books`, `book_copies`, `loans`), dan status migrasi (`php artisan migrate:status`).
5. **Aktifkan kembali aplikasi** dan lakukan smoke test:
   ```bash
   php artisan optimize:clear
   php artisan up
   ```

---

## 14. Prosedur Rollback Deployment

Pahami perbedaan empat strategi pemulihan berikut sebelum mengambil tindakan:

- **Rollback Kode Aplikasi (Prioritas Pertama untuk Bug Aplikasi)**: Mengembalikan source code dan aset frontend (`public/build/`) ke rilis stabil sebelumnya tanpa mengubah database.
- **Forward-Fix**: Merilis perbaikan cepat (*hotfix*) di atas rilis berjalan jika penyebab bug sudah jelas dan kecil.
- **Rollback Migration**: Mengembalikan skema database dengan `php artisan migrate:rollback`. **JANGAN jadikan ini langkah rollback otomatis**, karena `down()` dapat menjalankan `dropTable` atau `dropColumn` yang **menghapus data** secara permanen. Hanya jalankan setelah dampak terhadap data dipahami sepenuhnya.
- **Restore Database dari Backup**: Digunakan jika rilis baru sudah mengubah/merusak data dan skema tidak lagi kompatibel dengan kode rilis sebelumnya.

**Langkah Rollback Kode Aplikasi**:
1. Aktifkan maintenance mode (`php artisan down`).
2. Kembalikan kode ke tag/commit rilis sebelumnya dan pastikan aset frontend (`public/build/`) serta `composer install --no-dev --optimize-autoloader` sesuai dengan rilis tersebut.
3. Pastikan skema database saat ini tetap kompatibel dengan kode rilis sebelumnya.
4. Bersihkan dan bangun ulang cache:
   ```bash
   php artisan optimize:clear
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
5. Aktifkan aplikasi (`php artisan up`) dan lakukan **smoke test** (cek `/up`, login, katalog, dan alur peminjaman).

---

## 15. Verifikasi Aplikasi Setelah Deployment (Wajib)

1. Buka `/up` untuk memastikan health check Laravel merespons `200 OK`.
2. Buka halaman utama `/` dan `/catalog` sebagai guest, lalu pastikan aset CSS/JS termuat tanpa error console.
3. Login sebagai admin (dan segera ubah password default), coba unggah cover buku, pastikan gambar tampil di katalog, lalu uji ekspor laporan CSV.
4. Login sebagai member, ajukan peminjaman buku, dan pastikan notifikasi muncul setelah disetujui admin.
5. Periksa `storage/logs/laravel.log` untuk memastikan tidak ada error atau warning tak terduga.

---

## 16. Checklist Kesiapan Production

- [ ] `APP_ENV=production` dan `APP_DEBUG=false`
- [ ] `APP_KEY` production unik sudah di-generate
- [ ] `SESSION_SECURE_COOKIE=true` (jika menggunakan HTTPS) dan `SESSION_ENCRYPT=true`
- [ ] `LOG_LEVEL=warning`
- [ ] Kredensial database production terkonfigurasi aman di `.env` (di luar Git)
- [ ] Backup database sebelum deployment selesai dibuat dan terverifikasi
- [ ] `composer install --no-dev --optimize-autoloader` selesai
- [ ] `npm run build` selesai (aset `public/build/` tersedia)
- [ ] `php artisan migrate --force` selesai
- [ ] `php artisan storage:link` aktif
- [ ] Permission `storage/` dan `bootstrap/cache/` sesuai (`775`)
- [ ] `php artisan config:cache`, `route:cache`, dan `view:cache` selesai
- [ ] Password akun admin default segera diganti setelah seeding awal
- [ ] Smoke test pasca-deployment lulus (`/up`, login, upload cover, peminjaman, export CSV)
