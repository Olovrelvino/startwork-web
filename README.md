# StartWork

Platform lowongan kerja yang mempertemukan **Jobseeker** dengan **Employer**, dikelola oleh **Admin Internal**. Dibangun dengan Laravel sebagai migrasi website StartWork dari Squarespace ke web native.

## Fitur

**Publik / Jobseeker**
- Landing page, daftar lowongan (`/loker`) dengan pencarian dan filter, direktori perusahaan, artikel/blog, FAQ, About
- Daftar dan masuk dengan email atau Google
- Profil lengkap (pendidikan, pengalaman, skill, sertifikat, foto), unggah CV
- Lamar lowongan internal, simpan lowongan, pantau status lamaran

**Employer**
- Registrasi dua langkah (akun, lalu profil perusahaan)
- Kelola lowongan (buat, ubah, nonaktif) dan pelamar
- Paket langganan dan trial, pembelian dengan unggah bukti pembayaran

**Admin Internal**
- Dashboard, kelola perusahaan, lowongan, dan pelamar
- CMS artikel (editor berbasis blok, cover WebP)
- Kelola paket langganan dan verifikasi transaksi manual

**Lainnya**
- Nomor telepon tervalidasi format Indonesia: `08xxxxxxxxxx` (12 digit) atau `+628xxxxxxxxxx` (13 digit)
- Lowongan kedaluwarsa otomatis lewat scheduler (tiap menit)
- Animasi kartu landing page dengan [Motion](https://motion.dev)
- Header keamanan (`SecurityHeaders`) dan pemisahan akses berbasis role

## Teknologi

| Lapisan | Teknologi |
| --- | --- |
| Backend | PHP 8.3+, Laravel 13 |
| Frontend | Blade, Tailwind CSS 3, Alpine.js, Motion, Vite 8 |
| Database | SQLite (dev/test), MySQL (produksi) |
| Auth | Session Laravel, Google OAuth |
| Test | PHPUnit (`php artisan test`) |

## Instalasi lokal

Prasyarat: PHP 8.3+, Composer, Node.js 20+.

```bash
git clone https://github.com/Olovrelvino/startwork-web.git
cd startwork-web
composer setup          # install, .env, key, migrate, build aset
php artisan serve       # atau: composer dev
```

Konfigurasi `.env` yang perlu diisi untuk fitur tertentu:

```
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=http://localhost:8000/auth/google/callback
MAIL_*                  # SMTP untuk verifikasi email dan reset password
```

## Menjalankan test

```bash
composer test
```

## Struktur singkat

```
app/Http/Controllers/{Admin,Employer,Auth}   Controller per role
app/Http/Middleware                          EnsureAdmin, EnsureEmployer, SecurityHeaders
app/Rules/IndonesianPhone.php                Validasi nomor telepon
routes/{web,api,auth,console}.php            Rute halaman, API internal, auth, scheduler
resources/{views,js,css}                     Blade, modul JS per area, Tailwind
database/migrations                          Skema database
docs/                                        PRD, arsitektur, database, desain
tests/Feature                                Test per area
```

## Deploy (VPS)

Kebutuhan: PHP 8.3 + ekstensi umum, MySQL, Nginx (root ke `public/`), Node 20+.

```bash
git pull origin main
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize:clear && php artisan optimize
php artisan queue:restart
```

Wajib di server: cron `* * * * * php artisan schedule:run` dan worker `php artisan queue:work`. Folder `public/build` tidak disimpan di git, jadi selalu build saat deploy.

## Dokumentasi

Lihat folder [`docs/`](docs): `PRD.md`, `Architecture.md`, `Database.md`, `Design.md`.
