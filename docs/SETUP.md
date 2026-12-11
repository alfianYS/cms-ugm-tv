# Setup dan demo CMS UGM TV

Panduan menjalankan stack lokal CMS UGM TV dan Xibo. CMS menggunakan Laravel 13/Filament 5, PostgreSQL 16, Redis, serta media privat; Xibo merupakan stack terpisah dan hanya diakses melalui REST API.

## Prasyarat

- Docker Engine/Desktop dan Docker Compose v2.
- Git; PHP 8.4 dan Composer hanya diperlukan untuk pengembangan di host, bukan untuk menjalankan container.
- RAM: siapkan minimal 4 GB untuk CMS core. Jika mengaktifkan Reverb dan pgAdmin, siapkan sekitar 6 GB. Xibo adalah stack terpisah dan akan menambah kebutuhan memori secara bermakna; angka tersebut hanya estimasi, bukan hasil benchmark. Ukur penggunaan aktual dengan `docker stats` pada perangkat deployment.
- Port CMS `8080`; Reverb `8082` (opsional); pgAdmin `5050` (opsional); port Xibo sesuai konfigurasi stack resminya, contoh `8081`.

## Jalankan stack CMS

Dari root repository:

```bash
cp .env.example .env
```

PowerShell: `Copy-Item .env.example .env`. Ubah seluruh nilai `GANTI_DI_LOKAL` menjadi nilai acak yang hanya dipakai lokal. Jangan commit `.env`. Pastikan Docker network eksternal ada:

```bash
docker network create signage-net
```

Bila jaringan sudah ada, lanjutkan. Jalankan core; `core` merupakan profile default yang tercantum di `.env.example`:

```bash
docker compose up --build -d
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

Jika `APP_KEY` sudah dibuat, jangan regenerasi pada deployment yang memiliki data terenkripsi. Panel tersedia di <http://localhost:8080/admin>. Seeder lokal menyediakan akun demo (kata sandi `password`): `pengaju@example.com`, `approver@example.com`, `operator@example.com`, `admin@example.com`. Hanya untuk development terisolasi; ubah/hapus akun dan password sebelum deployment. Pendaftaran mandiri dan reset email tidak tersedia.

Profile opsional:

```bash
docker compose --profile realtime up --build -d   # Reverb
# atau

docker compose --profile dev up --build -d        # pgAdmin, lokal saja
# keduanya

docker compose --profile realtime --profile dev up --build -d
```

Tanpa profile `realtime`, gunakan tabel Filament dengan polling. Jangan expose pgAdmin ke jaringan publik. Profile `realtime` dapat diuji melalui private broadcast channel setelah nilai REVERB di `.env` ditetapkan.

## Jalankan stack Xibo

Xibo tidak dimasukkan dalam compose CMS. Ambil rilis resmi `xibo-docker` yang disetujui deployment; konfigurasi ini ditargetkan untuk Xibo CMS release-4.5.6. Ikuti petunjuk Xibo untuk instalasi dan port kustom (contoh host 8081). Sambungkan CMS container ke Docker network `signage-net` dan atur `XIBO_BASE_URL` ke nama host layanan Xibo yang dapat diakses dari container CMS (misalnya `http://cms-web`), bukan otomatis `localhost`. Lihat [xibo.md](xibo.md) untuk OAuth dan endpoint terverifikasi.

## Konfigurasi lingkungan

`.env.example` adalah daftar baseline, bukan kredensial siap produksi. Variabel penting:

- Laravel: `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `APP_TIMEZONE=Asia/Jakarta`, `APP_LOCALE=id`.
- PostgreSQL: `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
- Redis: `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT`; queue/cache/session memakai Redis.
- Mail/broadcast: `MAIL_MAILER=log`; `BROADCAST_CONNECTION=reverb` beserta `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`. Reverb optional; polling tersedia tanpa profile.
- File: `FILESYSTEM_DISK=media`; disk media harus privat.
- Profile dan dev tools: `COMPOSE_PROFILES`, `PGADMIN_DEFAULT_EMAIL`, `PGADMIN_DEFAULT_PASSWORD`.
- Signage: `SIGNAGE_DRIVER=fake|xibo`; `XIBO_BASE_URL`, `XIBO_CLIENT_ID`, `XIBO_CLIENT_SECRET`, `XIBO_TIMEOUT`, `XIBO_IMAGE_DURATION_SECONDS`.
- Upload/revisi: `MEDIA_MAX_IMAGE_MB` (default 10), `MEDIA_MAX_VIDEO_MB` (200), `MEDIA_ALLOWED_IMAGE`, `MEDIA_ALLOWED_VIDEO`, `REVISION_AUTOCLOSE_DAYS` (7).

Selaraskan batas upload dengan PHP-FPM, Livewire, dan Nginx saat mengubah limit video. Jangan log atau commit secret/token. `SIGNAGE_DRIVER=fake` tidak memerlukan kredensial Xibo.

## Demo end-to-end (driver fake)

1. Login sebagai `pengaju@example.com`; buat konten berjudul, deskripsi opsional, satu media valid dan waktu tayang; kirim.
2. Login sebagai `approver@example.com`; mulai review, lalu setujui.
3. Login sebagai `operator@example.com`; pilih layar contoh, buat jadwal di waktu yang akan datang, lalu terbitkan. Worker mengerjakan job; verifikasi `published`/status sinkronisasi pada resource dan activity log.
4. Pastikan hasil fake tercatat sebagai simulasi. Fake tidak membuktikan tampilan fisik atau playback Xibo.
5. Untuk uji expire, gunakan jadwal berakhir dan jalankan scheduler/job expiry dalam lingkungan uji; verifikasi `expired`. Hindari mengubah aturan jadwal di luar BR-016.
6. Uji pembatalan pada jadwal pending/synced dan pastikan status konten kembali `approved`, jadwal `cancelled`, serta log tercatat.

Untuk skenario Xibo, set driver `xibo`, OAuth dan URL sesuai jaringan, sinkronkan layar, terbitkan konten uji, dan inspeksi objek melalui CMS Xibo. Playback hanya dapat dikonfirmasi dengan player/display yang tersedia.

## Pemeriksaan dan operasi

```bash
docker compose config
docker compose ps
docker compose exec app php artisan about
docker compose exec app php artisan test
docker compose exec app ./vendor/bin/pint --test
docker compose exec app php artisan schedule:list
docker stats
```

Untuk kebutuhan uji yang memakai PostgreSQL, jalankan suite dengan koneksi PostgreSQL yang sama seperti aplikasi (misalnya dari container app). Pantau queue, scheduler, healthcheck, volume PostgreSQL/Redis dan storage media. Backup CMS PostgreSQL dan media secara terpisah; backup Xibo mengikuti prosedur Xibo.
