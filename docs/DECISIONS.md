# Keputusan teknis dan keputusan terbuka

## Keputusan implementasi

- Stack aplikasi adalah Laravel 13, Filament 5, PostgreSQL 16, Redis (queue/cache/session), storage media Laravel privat, dan empat role `pengaju`, `approver`, `operator`, `admin` sesuai PRD.
- Aksi perubahan status melewati `ContentWorkflowService`; transisi, keputusan, aktivitas sensitif, dan panggilan signage dicatat. Approval satu tingkat tanpa eskalasi.
- Media disimpan privat melalui disk `media`; akses unduh/pratinjau berotorisasi, bukan URL publik.
- Driver signage `fake` dipakai untuk demonstrasi tanpa Xibo. Driver `xibo` memakai REST API saja; tidak ada koneksi langsung ke database Xibo. Kontrak endpoint diperiksa terhadap definisi `docs/xibo-swagger.json` (API 4.5) dan harus dicocokkan lagi dengan instance deployment release-4.5.6.
- Xibo membuat objek media, layout fullscreen dan schedule. ID remote disimpan bertahap untuk mendukung retry idempoten; unpublish hanya menghapus event/layout terkait, bukan media library. `xibo:reconcile` hanya melaporkan perbedaan dan objek yatim.
- Notifikasi status memakai broadcast private channel bila Reverb tersedia; tabel permintaan Filament memakai polling sebagai fallback. Notifikasi tidak boleh mengekspos data kepada role/pemilik yang tidak berwenang.
- Penutupan revisi otomatis memakai konfigurasi `REVISION_AUTOCLOSE_DAYS` (default 7); transisi dilakukan lewat `ContentWorkflowService` dan dicatat di activity log.
- Waktu aplikasi dan integrasi menggunakan `Asia/Jakarta`. Jadwal wajib mulai tidak di masa lalu dan selesai setelah mulai (BR-016).
- Demo Xibo fisik dan memory benchmark belum diklaim selesai tanpa akses lingkungan/display nyata; hasil pengukuran dilakukan pada perangkat target menggunakan `docker stats`.

## Aturan penjadwalan lanjutan — keputusan eksplisit

PRD menyatakan aturan jadwal yang tumpang tindih, relasi jadwal operator dengan rentang tayang yang diminta, perilaku jadwal yang lewat selesai tanpa terbit, dan kapan tepatnya publikasi otomatis berjalan ditunda. Fase 10 tidak mengarang kebijakan baru: untuk MVP, hanya BR-016 yang ditegakkan. Sebelum go-live, pemilik proses/BTD bersama operator harus memutuskan dan mendokumentasikan aturan berikut sebagai perubahan PRD/Business Rule tersendiri:

1. Apakah dua schedule boleh overlap pada layar/display group yang sama, dan bagaimana konflik diselesaikan.
2. Apakah rentang waktu yang dipilih operator harus berada dalam/beririsan dengan requested start/end, serta kebijakan timezone.
3. Nasib schedule `scheduled` yang melewati `end_at` tetapi tidak pernah berhasil publish.
4. Trigger dan waktu publikasi otomatis relatif terhadap `start_at`, termasuk toleransi keterlambatan dan retry.

Keputusan tetap terbuka untuk otoritas proses; tidak ada default perilaku tambahan dalam kode fase ini.

## Serah terima / hal yang harus diputuskan IT UGM

- Hosting produksi, jaringan, TLS, domain, observability, backup/restore PostgreSQL serta media, retention, dan pemulihan bencana.
- SSO UGM: saat ini login lokal; kolom `sso_id` tersedia. Reset password email dinonaktifkan sampai mail service ditetapkan.
- Object storage: disk lokal privat saat ini; IT dapat merencanakan migrasi ke backend kompatibel Filesystem melalui konfigurasi.
- Xibo produksi: URL, OAuth client/scope minimum, kredensial rahasia, ACL jaringan, release dan display/player. Physical playback belum dibuktikan tanpa perangkat.
- Kebijakan paparan pgAdmin: hanya profile development; tidak untuk akses publik. IT harus menentukan apakah tooling admin database produksi diperlukan dan dengan kontrol apa.
- RAM/CPU: estimasi dokumentasi bukan hasil benchmark; ukur gabungan stack CMS dan Xibo pada laptop/server sasaran sebelum menetapkan kapasitas.
- Validasi bahwa Filament/Livewire diterima untuk handover sebagai frontend aplikasi.
