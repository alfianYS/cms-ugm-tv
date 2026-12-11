# Keputusan dan pertanyaan terbuka

## Integrasi Xibo release-4.5.6
- Endpoint/payload integrasi harus diverifikasi terhadap Swagger instance di `docs/xibo-swagger.json`; interaksi hanya REST API.
- Pemeriksaan Swagger menunjukkan `/schedule` memerlukan `eventTypeId`, `displayOrder`, `isPriority`, `displayGroupIds`, `fromDt`. Untuk full-screen layout API mengembalikan `layoutId`, yang digunakan sebagai campaign ID pada `POST /schedule`.
- Belum diverifikasi apakah operasi delete layout boleh menghapus layout yang dibuat bersama oleh jadwal lain; implementasi harus tetap hanya menghapus ID yang dimiliki schedule aplikasi.
- Verifikasi uji database dan pemanggilan live Xibo menunggu Docker daemon dan instance beraksesibel.

## Keputusan aturan waktu
- Pengiriman waktu jadwal menggunakan `Asia/Jakarta` seperti PRD. Tidak menambah aturan penjadwalan di luar BR-016.
