# Setup lokal CMS UGM TV — Fase 1

Panduan ini untuk setup lokal Laravel 13 dan Filament 5, termasuk empat role dan akun uji. Fase 2 tidak termasuk.

## Prasyarat

- Docker Engine dan Docker Compose v2.
- RAM minimal 4 GB untuk stack inti; 6 GB jika Reverb, pgAdmin, dan Xibo aktif bersamaan. Estimasi awal; pantau pemakaian aktual dengan `docker stats`.
- Port host 8080, 8082 (Reverb opsional), dan 5050 (pgAdmin opsional) tersedia.

## Persiapan

Dari root repo:

```bash
cp .env.example .env
docker network create signage-net
```

Ganti nilai `GANTI_DI_LOKAL` di `.env` dengan nilai lokal unik. Jangan commit `.env`. Jika `signage-net` sudah ada, abaikan pesan bahwa jaringan tersebut ada. Kredensial Xibo tidak digunakan ketika `SIGNAGE_DRIVER=fake`.

## Jalankan aplikasi

```bash
docker compose up --build -d
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

Panel: <http://localhost:8080/admin>. Akun uji lokal (kata sandi semua `password`):

| Role | Email |
|---|---|
| pengaju | `pengaju@example.com` |
| approver | `approver@example.com` |
| operator | `operator@example.com` |
| admin | `admin@example.com` |

Akun demo hanya untuk lokal; jangan gunakan kata sandi ini pada server publik. Hanya pengguna aktif dapat masuk. Reset kata sandi melalui email dimatikan.

## Profile opsional

```bash
docker compose --profile core --profile realtime up --build -d
docker compose --profile core --profile dev up --build -d
docker compose --profile core --profile realtime --profile dev up --build -d
```

`realtime` menjalankan Reverb; `dev` menjalankan pgAdmin. Kredensial pgAdmin berasal dari `PGADMIN_DEFAULT_EMAIL` dan `PGADMIN_DEFAULT_PASSWORD` di `.env`; jangan publikasikan layanannya.

## Konfigurasi dan pemeriksaan

Aplikasi menggunakan zona waktu `Asia/Jakarta`, locale/fallback `id`, PostgreSQL 16, Redis untuk cache/session/queue, disk media privat, dan driver signage `fake`. Batas upload video 200 MB; sesuaikan batas PHP dan Nginx bersama-sama jika diubah.

```bash
docker compose config
docker compose ps
docker compose exec app php artisan about
docker compose exec app php artisan test
docker compose exec app ./vendor/bin/pint --test
docker stats
```

Jalankan test dan Pint sebelum commit. Composer memasang dependency dari `composer.lock`; Boost hanya tersedia sebagai dependency development.
