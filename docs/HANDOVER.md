# Daftar serah terima ke IT UGM

Status ini merangkum komponen yang perlu disediakan, diputuskan, dan diverifikasi IT sebelum deployment/operasi. Item bertanda **Menunggu IT** bukan klaim bahwa akses atau konfigurasi produksi sudah tersedia.

## Infrastruktur dan operasi — Menunggu IT

- [ ] Tetapkan hosting produksi, domain, TLS/certificate, routing, firewall, akses administrator dan kebijakan keamanan.
- [ ] Sediakan Docker runtime/orkestrasi yang disetujui, kapasitas CPU/RAM/storage, serta prosedur deploy/rollback.
- [ ] Tetapkan konfigurasi PostgreSQL 16 dan Redis produksi, kredensial secret manager, backup/restore, retensi, pemantauan, alert, dan pemulihan bencana.
- [ ] Tentukan penggunaan dan kapasitas storage media privat, backup file, retensi, serta rencana migrasi ke object storage bila diperlukan.
- [ ] Putuskan apakah pgAdmin boleh dipakai; profile `dev` hanya untuk lokal dan tidak boleh diekspos ke publik.
- [ ] Ukur penggunaan memori/CPU aktual stack CMS dan Xibo pada mesin target dengan `docker stats`; estimasi lokal di `SETUP.md` bukan benchmark produksi.

## Identitas, akun, dan tata kelola — Menunggu IT/BTD

- [ ] Putuskan dan integrasikan SSO UGM. Aplikasi saat ini menggunakan login lokal dan memiliki `users.sso_id` nullable.
- [ ] Tetapkan kebijakan lifecycle akun, pemilik role, provisioning/deprovisioning, password admin, MFA bila diwajibkan, dan proses audit akses.
- [ ] Mail service belum dikonfigurasi; reset password melalui email sengaja dinonaktifkan. Tetapkan jalur pemulihan akun dan mail provider sebelum mengubah kebijakan.
- [ ] Ganti atau hapus seluruh akun demo seeder dan kredensial lokal sebelum produksi; jangan menggunakan password demo `password`.

## Xibo dan player — Menunggu IT

- [ ] Sediakan Xibo CMS produksi, catat versi aktual (target adapter release-4.5.6), URL, dan akses jaringan dari app serta queue worker.
- [ ] Buat OAuth client/service account dengan scope/hak minimum untuk display/group, upload media, layout dan schedule; kirim Client ID/Secret melalui secret manager, bukan Git atau log.
- [ ] Daftarkan display/display group, resolusi/orientasi, serta pemetaan layar; sinkronkan lewat REST API.
- [ ] Sediakan Xibo Player/display uji jika perlu membuktikan playback. Status aplikasi `published` hanya menandai proses API berhasil dan tidak membuktikan konten sedang tampil.
- [ ] Jalankan uji integrasi pada instance yang disetujui dan `php artisan xibo:reconcile`; periksa media, layout, schedule dan prosedur unpublish.

## Keputusan produk/operasi yang terbuka

- [ ] Konfirmasi Filament 5/Livewire dapat diterima sebagai frontend handover.
- [ ] Pemilik proses memutuskan kebijakan overlap schedule, hubungan waktu operator dengan requested window, perilaku schedule lewat waktu akhir yang belum publish, dan trigger publikasi otomatis. Saat ini hanya BR-016 diterapkan; jangan menganggap aturan tambahan sudah ditetapkan.
- [ ] Tetapkan default final untuk batas upload (gambar 10 MB, video 200 MB), rentang revisi basi (default 7 hari), zona waktu Asia/Jakarta dan retensi activity log.
- [ ] Tentukan siapa menangani kegagalan Xibo, queue, scheduler, rekonsiliasi, dan eskalasi insiden.

## Bukti dan bahan serah terima

- [ ] Lengkapi runbook deployment, konfigurasi environment tanpa secret, backup/restore drill, rotasi credential, monitoring dan rollback.
- [ ] Catat hasil pengujian semua acceptance criteria terhadap PostgreSQL serta versi image/runtime yang diuji.
- [ ] Lampirkan rekaman demo end-to-end (pengaju mengirim → approver menyetujui → operator menjadwalkan/menerbitkan → expired, termasuk pembatalan jadwal).
- [ ] Catat hasil verifikasi Xibo live dan keterbatasan playback bila player fisik tidak tersedia.
- [ ] Pastikan repository tidak memuat `.env`, token, password nyata atau data pribadi; rahasia produksi hanya melalui kanal aman milik IT.
