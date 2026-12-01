# Laporan Testing End-to-End — ERP CV. Global Artha Yasa

Tanggal uji: Sabtu, 28 November 2026 · Acuan: dokumen klien *"Alur Proses Bisnis End-to-End Sistem ERP"*
(4 role: Master, ASM, Sales, Logistik) dan *"Panduan Metrik Penjualan & Distribusi"* (NOO / RO).

Testing dilakukan dengan **dua cara** dan keduanya **disimpan (tidak dihapus)**:

| | Cara | Di mana | Data |
|---|---|---|---|
| A | **Test otomatis** (PHPUnit) — alur lengkap 4 role lewat route/HTTP asli | `tests/Feature/EndToEnd/AlurBisnisEndToEndTest.php` | Database tes sementara (SQLite), bisa dijalankan ulang kapan saja |
| B | **Uji langsung di browser** pada aplikasi yang berjalan (port 8000, MySQL `erp_gay`) | Screenshot di `docs/testing-e2e/screenshots/` | **Data tetap ada di database** — bisa dilihat dengan login tiap role |

---

## A. Test otomatis

Jalankan:

```bash
php artisan test tests/Feature/EndToEnd        # hanya test E2E (± 8 detik)
php artisan test                               # seluruh test (934 test)
```

Hasil terakhir: **2 test, 545 assertion — lulus**; seluruh suite **934 test lulus**.

File test ditulis dengan komentar Bahasa Indonesia per langkah (`// ===== LANGKAH n — ... =====`),
jadi bisa dibaca seperti skenario. Isinya:

**Test 1 — `test_alur_bisnis_lengkap_sesuai_dokumen_klien`** (waktu dibekukan 23–25 Nov 2026 WIB)

| Langkah | Role | Yang diuji |
|---|---|---|
| 1 | Master | Membuat area, akun ASM & Logistik, outlet dengan titik GPS |
| 2 | Logistik → Master | Ajukan 2 SKU → disetujui; input stok 3 produk/area → stok baru muncul setelah disetujui; edit stok → disetujui |
| 3 | Master / ASM | Rotasi area ASM; ASM ajukan akun Sales baru (belum bisa login sebelum disetujui Master); rotasi area Sales; Mapping Task |
| Komunikasi | Master ↔ ASM, Sales | Pesan masuk, tanda belum dibaca, balasan terlihat di Master |
| 4a | Sales | Absen pagi 07.45 (tepat waktu, area rotasi), Jadwal Area & daftar task |
| 4b | Sales | Check-in outlet (GPS ± 33 m + foto) dari task |
| 5 | Sales | Take order saat kunjungan → menunggu ASM; stok belum terpotong; laporan kunjungan menutup task |
| 6 | Sales → ASM | Titip konsinyasi → divalidasi ASM (stok area turun, stok outlet naik); lapor terjual + bayar sebagian dengan Nota Lunas; retur |
| Pengajuan | Sales → ASM, ASM → Master | Izin Sales (ASM), cuti ASM (Master), perubahan data outlet (Master) |
| 7 | ASM (akhir hari) | Verifikasi order (stok terpotong, outlet jadi **NOO**), Kasir, validasi retur & lapor, piutang, verifikasi absen Sales, kotak approval kosong |
| 7b | ASM | Order kedua outlet yang sama → status **NOO → RO** |
| 7c | Sales → ASM | Pembayaran konsinyasi dengan nota, sisa jadi piutang |
| 8 | Master / ASM | Angka dashboard, laporan logistik "Pengiriman ke outlet", export Excel: Order, Piutang, Tugas, Visit, Map Visit, Stok |

**Test 2 — `test_jalur_penolakan_tidak_mengubah_stok_maupun_status`**: SKU ditolak Master, check-in di luar radius
ditolak, order/titip/izin ditolak ASM tanpa mengubah stok/status, Kasir menolak pelunasan tanpa Nota Lunas.

---

## B. Uji langsung di browser (data tetap tersimpan)

Akun: `master`, `suwanto` (ASM), `deden` (Sales), `logistik` — password `password`.
Semua data uji diberi awalan **"E2E"** supaya mudah dikenali.

| No | Role | Aksi | Hasil | Screenshot |
|---|---|---|---|---|
| 1 | Logistik | Ajukan SKU baru **E2E Teh Pucuk Harum 350ml** (Rp4.000/botol) | Terkirim, menunggu Master | 01, 02 |
| 2 | Master | Tinjau & setujui SKU | Disetujui | 03–05 |
| 3 | Logistik → Master | Input stok 100 botol di Mojokerto → disetujui | Stok area 100 | 06–09 |
| 4 | ASM | Mapping Task untuk Deden: Warung Bu Sri & Toko Makmur Jaya | 2 task dibuat | 10, 11 |
| 5 | Sales | Absen pagi (GPS + selfie) | Tercatat | 12–14 |
| 6 | Sales | Check-in Warung Bu Sri dari task (GPS + foto toko) | Kunjungan berjalan | 15–17 |
| 7 | Sales | Take order 12 botol Teh Pucuk + 5 Kopi Kapal Api | **SO-20261128-0001** Rp123.000, menunggu ASM | 18–20 |
| 8 | Sales | Titip konsinyasi (jumlah salah terisi 1) | KSG-…-0001 menunggu ASM | 21, 22 |
| 9 | Sales | Laporan kunjungan "Ada order" + foto → selesai | Task selesai | 23, 24 |
| 10 | Sales | Ajukan izin 30 Nov; absen sore | Menunggu ASM; absen lengkap | 25–27 |
| 11 | ASM | Kotak Approval: 4 dokumen menunggu | Order, Titip, Izin, Absen | 28 |
| 12 | ASM | **Tolak** titip yang salah (dengan alasan) | Stok tidak berubah | 29, 36 |
| 13 | ASM | Verifikasi order | **Stok terpotong**, outlet jadi **NOO** | 30–32 |
| 14 | ASM | Setujui izin Sales; verifikasi absen Sales | Kotak approval kosong | 33–35 |
| 15 | Sales → ASM | Titip ulang **20 botol** (Rp80.000) → divalidasi | Stok area −20, stok outlet +20 | 37–39 |
| 16 | Sales → ASM | Lapor terjual 15 botol (Rp60.000) → disetujui | Jadi piutang Rp60.000 | 40–42 |
| 17 | ASM (Kasir) | Pelunasan **tanpa Nota Lunas** | **Ditolak**: "Bukti pembayaran (Nota Lunas) wajib diunggah." | 43, 44 |
| 18 | ASM (Kasir) | Pelunasan Rp60.000 **dengan Nota Lunas** | Lunas, piutang Rp0 | 45, 46 |
| 19 | Master ↔ ASM, Sales | Pesan "Revisi laporan" ke ASM & info produk ke Sales; keduanya membalas | Terkirim & dibalas | 47–49, 57 |
| 20 | ASM → Master | Cuti 7–8 Des → disetujui Master | Disetujui | 50, 51 |
| 21 | Master | Dashboard, outlet, Laporan Logistik, Sharelive, Export | Angka konsisten (lihat bawah) | 52–56 |
| 22 | Sales / ASM | Detail absen (peta + foto), dashboard ASM | Tampil benar | 58–60 |

**Cek konsistensi angka di Dashboard Master setelah uji:** Omzet **Rp123.000** (order terverifikasi) ·
Konsinyasi **Rp80.000**, sisa di outlet **Rp20.000** (5 botol) · Pembayaran konsinyasi **Rp60.000** ·
Piutang **Rp0** · Warung Bu Sri status **NOO** · Laporan Logistik "Pengiriman ke outlet": 2 dokumen, **37 unit**
(12 + 5 order, 20 titip).

---

## Bug yang DITEMUKAN oleh testing ini (semua sudah diperbaiki)

| # | Bug | Dampak | Perbaikan |
|---|---|---|---|
| 1 | Jam absen disimpan sebagai jam WIB padahal database dibaca UTC | Jam absen tampil **+7 jam** (absen 07.30 terlihat 14.30) dan status **terlambat salah** — ASM & Sales | `AttendanceService` menyimpan dalam UTC; test regresi ditambahkan |
| 2 | Kolom `visits.check_in_at` di MariaDB otomatis "ON UPDATE CURRENT_TIMESTAMP" | **Jam check-in kunjungan tertimpa** setiap data kunjungan diubah (mis. saat selesai) | Migration `2026_11_28_200000_fix_visits_check_in_at_on_update` |
| 3 | `public/storage` berupa folder biasa, bukan link | **Foto absen/produk tidak bisa dibuka (403)** | `php artisan storage:link` (lihat catatan deploy) |
| 4 | Layout tidak mencetak `@stack('scripts')` | Form **Pengajuan Cuti ASM** (hitung hari kerja, batas tanggal) & **peta detail absensi** ASM/Sales tidak jalan | `@stack('scripts')` di layout panel; test regresi ditambahkan |
| 5 | Pesan sukses lapor konsinyasi selalu "pembayaran tercatat" | Menyesatkan bila belum ada pembayaran | Pesan menyesuaikan (jadi piutang, lunasi lewat Kasir) |
| 6 | Catatan export Piutang "Modul Kasir belum tersedia" | Teks usang | Diperbarui |

## Catatan untuk deploy ke server

- Jalankan `php artisan migrate` (ada migration perbaikan kolom kunjungan) dan `php artisan storage:link`.
- Data kunjungan lama di database lokal yang sudah selesai sebelum perbaikan #2 bisa punya jam check-in yang salah.
- Saat uji di browser, status absen tercatat "Terlambat" karena uji dilakukan malam hari (19.24 WIB) — perilaku benar.
