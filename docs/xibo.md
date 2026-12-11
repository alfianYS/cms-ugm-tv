# Integrasi Xibo CMS release-4.5.6

Integrasi ditargetkan untuk Xibo CMS release-4.5.6; definisi API yang disimpan di `docs/xibo-swagger.json` berlabel API 4.5. Selalu cocokkan ulang dengan Swagger instance aktual sebelum produksi. CMS UGM TV berkomunikasi melalui REST API saja; aplikasi tidak boleh tersambung langsung ke MySQL milik Xibo.

## Topologi jaringan

Jalankan Xibo melalui stack resmi `xibo-docker` yang terpisah. CMS Compose menggunakan Docker network eksternal `signage-net`; buat sekali dengan `docker network create signage-net`. Sambungkan layanan Xibo CMS web ke network tersebut atau gunakan URL host yang dapat dijangkau container CMS. Dari container, `localhost` menunjuk ke container itu sendiri: gunakan nama layanan pada network bersama (contoh `http://cms-web`) atau konfigurasi host yang benar. Contoh URL browser `http://localhost:8081` hanya sesuai bila port host Xibo dipetakan ke 8081; jangan asumsikan URL tersebut valid dari container aplikasi.

Queue worker dan aplikasi perlu akses jaringan ke Xibo. Jangan buka database Xibo ke CMS. Port Xibo/player ditentukan oleh konfigurasi stack resmi dan lingkungan operator.

## Aplikasi OAuth

Di Xibo CMS, buat OAuth client/service application yang diizinkan untuk operasi API yang diperlukan oleh operator. Gunakan client credentials, salin Client ID dan Client Secret ke `.env` lokal sebagai `XIBO_CLIENT_ID` dan `XIBO_CLIENT_SECRET`, dan jangan simpan nilainya di repository, tiket, output, maupun log. Pilih hak minimum untuk membaca display/display group, mengunggah library media, membuat layout/schedule, dan menghapus event/layout yang dibuat aplikasi. Konfirmasi nama/scope grant dan permission terhadap instalasi aktual; kebijakan akses dapat berbeda menurut deployment.

Atur:

```dotenv
SIGNAGE_DRIVER=xibo
XIBO_BASE_URL=http://cms-web
XIBO_CLIENT_ID=isi-lokal
XIBO_CLIENT_SECRET=isi-lokal
XIBO_TIMEOUT=30
```

`XiboClient` menggunakan endpoint dokumentasi `/api/authorize/access_token` dengan `client_credentials`, menyimpan token cache sampai sebelum expiry, dan mengirim Bearer token. Xibo menerbitkan ulang token saat perlu.

## Operasi API yang digunakan

Payload harus tetap merujuk pada `docs/xibo-swagger.json` dan diverifikasi terhadap Swagger instance aktual:

- `GET /api/display` dan `GET /api/displaygroup` untuk layar/grup.
- `POST /api/library` multipart dengan field `files` dan opsional `name`; ID media dicatat.
- `POST /api/layout/fullscreen` membuat layout; media ID, tipe, resolusi bila tersedia, dan durasi gambar dipakai.
- `POST /api/schedule` mengatur event ke display group dengan field yang diwajibkan API, termasuk jenis event, urutan, prioritas, grup, serta rentang waktunya.
- `DELETE /api/schedule/{eventId}` dan `DELETE /api/layout/{layoutId}` menarik objek yang dimiliki jadwal aplikasi. Media library tidak dihapus otomatis.
- `GET /api/schedule` dipakai oleh `php artisan xibo:reconcile`; perintah hanya melaporkan ketidaksesuaian/objek yatim, tidak menghapus otomatis.

Publikasi dibuat idempoten dengan menyimpan ID remote setelah setiap tahap sehingga retry melanjutkan objek parsial. Jangan hapus objek Xibo di luar alur unpublish terotorisasi.

## Verifikasi dan batas pratinjau

Gunakan terlebih dahulu `SIGNAGE_DRIVER=fake` untuk demo alur aplikasi. Untuk integrasi nyata, sinkronkan layar, uji token, terbitkan satu konten non-produksi, lalu periksa media, layout, dan schedule pada antarmuka Xibo. Jalankan `php artisan xibo:reconcile` sebelum/sesudah pengujian.

Keberhasilan API atau status `published` hanya membuktikan proses pengiriman berhasil; bukan bukti media sedang diputar atau terlihat pada display. Pratinjau di CMS bergantung pada akses media melalui aplikasi dan tidak memvalidasi rendering/player Xibo. Verifikasi fisik memerlukan Xibo Player/display yang dapat diakses; jika tidak tersedia, catat keterbatasan ini pada berita acara handover. `Http::fake()` menguji kontrak adapter tetapi bukan integrasi live.
