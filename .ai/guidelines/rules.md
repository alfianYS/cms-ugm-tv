# Aturan Wajib AI Agent — CMS UGM TV

1. Kerjakan HANYA satu fase per sesi sesuai urutan pada Bagian 6.12 PRD_v1.2.md. Jangan melompat ke fase berikutnya tanpa persetujuan.
2. Baca dokumentasi versi paket yang terpasang di `composer.json`/`composer.lock` atau `vendor/` (atau via Laravel Boost) sebelum menulis kode. Jangan menebak sintaks Laravel 13, Filament 5, Livewire 4, atau spatie/laravel-activitylog v5 dari ingatan versi lama.
3. DILARANG mengakses database MySQL Xibo secara langsung. Integrasi hanya melalui REST API lewat interface `SignagePublisher`.
4. DILARANG mengubah kolom `status` pada `content_requests` di luar `ContentWorkflowService`.
5. DILARANG menambah fitur di luar Bagian 2.6 dan dilarang menambah paket di luar Bagian 6.1 & 6.1.1 tanpa persetujuan.
6. DILARANG membuat player sendiri, heartbeat layar, caching aset perangkat, atau memasang Octane, Horizon, dan Sanctum.
7. Semua file media wajib disimpan dan dibaca melalui `Storage::disk('media')` (disk lokal privat). Dilarang membuat URL publik untuk media; gunakan rute berotorisasi `GET /media/{asset}`.
8. Jangan menebak endpoint Xibo; wajib merujuk `docs/xibo-swagger.json` sebelum menulis kode `XiboClient` dan `XiboPublisher`.
9. Jangan menambah aturan penjadwalan di luar BR-016; catat pertanyaan yang muncul di `docs/DECISIONS.md`.
10. Jangan menyimpan kredensial/secret di repository.
11. Wajib menulis feature test untuk setiap AC pada fase terkait dan menjalankan `php artisan test` serta `./vendor/bin/pint` sebelum menandai fase selesai.
