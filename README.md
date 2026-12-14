# Omah Visual Kamera ERP

Sistem pembukuan terintegrasi untuk Omah Visual Kamera, pengganti spreadsheet "Omah Visual Pembukuan" dan "KASIR 1".
Dibangun dengan Laravel 13 + MySQL + Tailwind.

## Menjalankan di komputer lokal

```sh
brew services start mysql        # nyalakan MySQL
php artisan serve                 # buka http://localhost:8000
```

Login awal: email & password owner dibuat saat `php artisan migrate --seed` — diambil dari `ERP_OWNER_EMAIL` / `ERP_OWNER_PASSWORD` di `.env`, atau password acak yang ditampilkan di terminal bila dikosongkan. Ganti password di menu Pengguna setelah login pertama.

Panduan deploy ke server Ubuntu: lihat [DEPLOY.md](DEPLOY.md).

Instalasi dari awal (komputer baru):

```sh
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate
mysql -uroot -e "CREATE DATABASE omah_visual_erp"
php artisan migrate --seed
```

## Alur kerja

| Peran | Pekerjaan harian |
|---|---|
| Kasir | Invoice Sewa → booking, terima DP/pelunasan (Tunai, BCA, QRIS), proses ambil & kembali alat, cetak nota, kirim WhatsApp |
| PIC Inventaris | Unit Rental → status, posisi rak, log cek/maintenance/rusak/hilang |
| Akuntan | Jurnal umum (biaya operasional), aset baru, posting penyusutan bulanan, bagi hasil investor, tutup buku |
| Owner | Semua menu + dashboard + kelola pengguna |

## Jurnal otomatis

| Kejadian | Jurnal |
|---|---|
| DP sebelum alat diambil | Dr Kas/Bank — Kr Uang Muka Pelanggan (21200) |
| Alat diambil | Dr Uang Muka + Dr Piutang + Dr Diskon — Kr Pendapatan Sewa (41000) |
| Pelunasan setelah diambil | Dr Kas/Bank — Kr Piutang Usaha (11400) |
| Denda saat kembali | Dr Piutang — Kr Pendapatan Denda (42000) |
| Booking batal | DP dikembalikan (Kr Kas) atau hangus (Kr Pendapatan Lain-lain) |
| Beli aset | Dr Peralatan (12100/12200) — Kr Kas/Bank |
| Penyusutan bulanan | Dr Beban Penyusutan — Kr Akumulasi Penyusutan |
| Aset hilang/dijual | Dr Akumulasi + Dr Beban Kehilangan — Kr Peralatan |
| Maintenance unit | Dr Beban Maintenance — Kr Kas/Bank |
| Bagi hasil investor | Dr Beban Bagi Hasil — Kr Hutang Bagi Hasil; saat dibayar Dr Hutang — Kr Kas/Bank |
| Tutup buku Desember | Akun pendapatan & beban ditutup ke Laba Ditahan |

Pemetaan kode akun ada di `config/erp.php`.

## Aturan penyusutan

Garis lurus: (harga perolehan − nilai sisa) ÷ umur bulan, dibulatkan ke Rp10.000, mulai bulan **setelah** pembelian.
Bulan terakhir menyesuaikan agar nilai buku akhir tepat sama dengan nilai sisa.

## Impor data lama

Menu **Impor Data** (atau `php artisan erp:import file.xlsx --cutover=2026-12-01`):
aset kantor, aset rental, dan inventory rental dari spreadsheet pembukuan; customer dari CSV sheet DATA CUSTOMER.

## Tes

```sh
php artisan test
```

## Modul Marketing & CRM (role `marketing`)

| Menu | Isi |
|---|---|
| Dashboard Marketing | KPI customer aktif/baru, repeat rate, biaya marketing vs omzet, CAC, segmentasi RFM, sumber customer, top 10 customer |
| CRM Customer | Daftar customer + segmen RFM & tier, filter, ekspor CSV untuk broadcast, tombol WhatsApp |
| Pengingat & Follow-up | Otomatis: ulang tahun, konfirmasi booking besok, minta review, tagihan, customer mulai pasif, hampers, konten; plus pengingat manual. Juga bisa dibuka kasir/akuntan |
| Program Loyalitas | Tier (Bronze–Platinum, bisa diubah): masuk bila jumlah sewa **atau** total belanja mencapai batas. Saran diskon tampil di form invoice |
| Hampers & Reward | Program dengan kriteria (min. sewa, min. belanja, periode, segmen) → calon penerima otomatis, status calon → disetujui → dikirim → diterima |
| Kalender Konten | Rencana konten per bulan, status, PIC, metrik (reach, ER, lead) + rekap performa per platform/pilar/format |
| Kampanye & ROI / Kode Promo | Kampanye dengan budget; kode promo dipakai kasir di invoice; ROI = (omzet terkait − biaya) ÷ biaya |
| Biaya Marketing | Dijurnal otomatis: iklan → 54000 Beban Iklan, lainnya (hampers, endorse, konten, event, cetak) → 55000 Beban Pemasaran; Kr kas/bank |

Segmen RFM (batas hari & jumlah sewa di `config/erp.php` → `marketing.rfm`): VIP (≥8 sewa, ≤60 hari), Loyal (≥4, ≤90 hari), Potensial (2–3, ≤60 hari), Baru (1, ≤60 hari), Berisiko hilang (≥3, lebih lama), Perlu perhatian, Tidak aktif (>180 hari), Belum pernah sewa.
Template pesan WhatsApp juga diatur di `config/erp.php` → `marketing.wa_templates`.

### Poin loyalitas
Customer dapat 1 poin tiap Rp10.000 nilai sewa (subtotal − diskon, denda tidak dihitung). Poin masuk saat alat dikembalikan. Penukaran: 1 poin = Rp100, minimal 50 poin, maksimal 50% subtotal. Poin dipakai di form invoice dan menjadi diskon (akun Diskon Sewa). Jika booking dibatalkan, poin dikembalikan. Aturan bisa diubah di Marketing → Program Loyalitas, dan marketing bisa menyesuaikan poin manual di halaman customer.
