# Konsep Project SIMRS

## Tujuan dokumen

Dokumen ini merangkum tujuan, keputusan struktur, ruang lingkup, dan arah tampilan project `mini-simrs`. Gunakan sebagai konteks saat melanjutkan pekerjaan di sesi baru. Rangkuman ini mencatat keputusan yang sudah dibahas; bagian yang belum diputuskan ditandai agar tidak dianggap sebagai keputusan final.

## Latar belakang

Project ini dikembangkan sebagai produk digital rumah sakit yang dapat dipakai oleh lebih dari satu rumah sakit. Pengembangan berangkat dari pengalaman dan referensi project yang sudah ada di:

- `D:\kantor\development\ID-Grow\worklist`
- `D:\kantor\development\ID-Grow\prima`
- `D:\kantor\development\ID-Grow\klinik`

Project Prima hanya boleh dibaca sebagai referensi. Jangan mengubah atau menyalin file dari sana tanpa instruksi terpisah.

Tujuan awal adalah menyiapkan arsitektur frontend terlebih dahulu, lalu mengembangkan tampilan sebelum backend lengkap tersedia. Pengguna kemudian memilih Laravel untuk backend. Karena beberapa jenis frontend akan dibuat, frontend dan backend perlu dipisah secara struktur dan tanggung jawab, tetapi aplikasi-aplikasi yang masih satu produk harus tetap mudah dijalankan bersama.

## Arah produk

SIMRS dirancang sebagai produk komersial yang dapat ditawarkan ke lebih dari satu klinik atau rumah sakit. Setiap rumah sakit/klinik memiliki konfigurasi dan status aktivasi paket masing-masing.

Peran dua aplikasi dalam siklus aktivasi dan komersial:

- **`monitoring-simrs`**: digunakan oleh pengelola produk/operator (dengan autentikasi dan RBAC internal 9 peran: `superadmin`, `admin`, `owner`, `finance`, `marketing`, `software`, `hardware`, `client`, `teknisi`) untuk mengelola klien/instalasi, paket, verifikasi pembayaran, serta menerbitkan aktivasi `simrs-client`.
  - Alur aktivasi mendukung **mode offline-first** (untuk rumah sakit dengan server jaringan lokal saja) dan **mode online** dengan **2 jalur**:
    1. **Jalur Offline (Manual Claim)**: `simrs-client` menghasilkan kode permintaan/identitas instalasi → operator memprosesnya di `monitoring-simrs` menjadi **secret data / token aktivasi ter-sign** → dikirim ke IT RS untuk diinput/diunggah ke `simrs-client`. Mode offline **hanya menggunakan paket masa berlaku (kontrak)** tanpa pemotongan saldo per pasien.
    2. **Jalur Online (Direct / Link Claim & Sinkronisasi)**: jika server `simrs-client` terhubung internet, aktivasi dapat dilakukan melalui **link / direct claim**, dan mendukung **mode saldo** (pemotongan saldo tersinkronisasi antara `simrs-client` ↔ `monitoring-simrs`) maupun mode kontrak bulanan.
- **`simrs-client`**: aplikasi operasional yang **di-install di masing-masing rumah sakit/klinik** (on-premise) dan mengonsumsi hasil aktivasi untuk membuka fitur sesuai paket yang dibeli.

Skema komersial yang direncanakan mencakup dua skenario:

1. **Berbasis Saldo (Khusus Mode Online)**: saldo dikurangi per siklus layanan pasien secara idempoten (1 kali per kunjungan/*encounter*), dipicu saat **pemeriksaan dokter, pengisian SOAP, dan pembaruan rekam medis pasien** selesai/terjadi, dan disinkronkan ke `monitoring-simrs`.
2. **Berbasis Kontrak / Masa Berlaku (Online & Offline)**: masa aktif berbasis periode waktu (catatan aktivasi hingga tanggal kedaluwarsa) dengan jumlah pasien tidak dibatasi selama kontrak berlaku.
3. **Penanganan Saldo Sisa**: jika terjadi penggantian/pembaruan paket, saldo sisa tidak otomatis digabung ke paket baru melainkan **dihapus/di-reset** dari saldo aktif dan diselesaikan di luar sistem; sistem wajib menyimpan **riwayat perubahan dan catatan penanganan saldo sisa**.

Mekanisme penegakan (enforcement) atas status aktivasi/saldo difokuskan pada **penguncian sistem cetak**: ketika paket tidak aktif atau saldo habis, seluruh penggunaan fitur cetak pada `simrs-client` akan dikunci.

Tahap awal pengembangan difokuskan untuk **menyusun layanan dasar klinis dan operasional terlebih dahulu tanpa integrasi SATUSEHAT dan BPJS Kesehatan**, hingga seluruh alur inti di klinik maupun rumah sakit berjalan normal.

Modul yang disebut dalam ruang lingkup awal:

- Antrian
- HRIS
- Rawat Jalan (RAJAL)
- Inventaris
- Farmasi
- Billing

Modul perlu memiliki batas yang jelas agar pengembangan dan perubahan pada satu modul tidak menimbulkan ketergantungan yang tidak perlu pada modul lain. Ketika suatu alur bisnis memang membutuhkan data lintas modul, integrasinya perlu dirancang secara eksplisit.

## Struktur aplikasi yang disepakati

Project berada di:

`D:\kantor\development\ID-Grow\DevLab\mini-simrs`

Project memiliki dua aplikasi yang berbeda:

```text
mini-simrs/
├── monitoring-simrs/
│   ├── src/                 # Frontend Monitoring SIMRS
│   ├── static/server/       # Backend Laravel untuk Monitoring SIMRS
│   └── ...
└── simrs-client/
    ├── src/                 # Frontend utama SIMRS Client
    ├── plugins/             # Tampilan tambahan yang dibangun terpisah
    │   ├── floorplan/
    │   ├── kiosk/
    │   └── display/
    ├── static/server/       # Backend Laravel untuk SIMRS Client
    └── ...
```

`monitoring-simrs` dan `simrs-client` adalah aplikasi terpisah. Jangan menyatukannya menjadi satu frontend. Keduanya memiliki fungsi dan tampilan yang berbeda.

Folder `plugins` berada di dalam `simrs-client`. Floorplan editor, kiosk, dan display adalah tampilan/hasil build terpisah dari frontend utama, tetapi tetap menjadi bagian dari backend `simrs-client`. Pengelompokan ini memungkinkan aplikasi utama dan tampilan khusus memiliki siklus build masing-masing tanpa membuat backend baru untuk setiap tampilan.

Laravel berada di `static/server` pada masing-masing aplikasi. Perintah `npm run dev:all` dimaksudkan untuk menjalankan frontend dan Laravel terkait secara bersamaan selama pengembangan. Detail port dan perintah spesifik harus diperiksa pada konfigurasi project terkini sebelum digunakan.

## Prinsip arsitektur

- Pertahankan pemisahan `monitoring-simrs` dan `simrs-client`.
- Pisahkan tanggung jawab frontend, plugin/tampilan tambahan, dan backend melalui struktur project, tanpa memaksa semua frontend menjadi satu aplikasi.
- Jangan membuat backend khusus untuk setiap plugin jika plugin tersebut masih bagian dari `simrs-client`.
- Tetapkan batas modul agar modul dapat dikembangkan secara mandiri.
- Rancang integrasi lintas modul melalui kontrak data/API yang jelas, bukan dengan ketergantungan tersembunyi.
- Rancang dukungan multi-tenant dengan isolasi data, konfigurasi tenant, dan kontrol akses yang eksplisit sebelum fitur tenant dipakai di produksi.
- Jangan menganggap desain teknis lisensi/saldo/aktivasi sudah selesai seluruhnya; detail aturan pemotongan saldo, proteksi anti-tampering/anti-replay, dan mekanisme penguncian cetak masih perlu dirinci sebelum implementasi produksi.
- Pada tahap awal, hindari membangun integrasi SATUSEHAT dan BPJS terlebih dahulu, namun jaga desain entitas inti (`Patient`, `Encounter/Kunjungan`, master referensi) agar tetap siap diekstensi di fase berikutnya.

## Arah UI & Sistem Desain

Seluruh panduan palet warna (6 pastel *Medica UI Kit*, token mode terang/gelap, standar kontras WCAG AA, tipografi, dan pola komponen yang diadaptasi dari `worklist/src/features/hris`) didokumentasikan terpusat pada [PALET-WARNA-DAN-UI.md](file:///D:/kantor/development/ID-Grow/DevLab/mini-simrs/PALET-WARNA-DAN-UI.md).

Ringkasan untuk halaman login Monitoring SIMRS ([LoginView.vue](file:///D:/kantor/development/ID-Grow/DevLab/mini-simrs/monitoring-simrs/src/views/LoginView.vue)):

- Halaman memakai area viewport penuh dengan komposisi 2 kolom (identitas & indikator kepercayaan di kiri, panel login terang di kanan).
- Menggunakan 6 warna pastel utama (`#BCE3FF`, `#C4F4E4`, `#D8D4FE`, `#FFD0E1`, `#F6F2A9`, `#FEE1C5`) sebagai aksen geometris dan tinta gelap `#18384F` untuk keterbacaan.
- Pada layar kecil, konten dan form disusun vertikal tanpa menghilangkan keterbacaan.

## Fungsionalitas login

UI login harus tetap terhubung ke autentikasi yang ada. Perilaku frontend yang sudah dibahas:

1. Meminta token CSRF dari `GET /api/csrf-token`.
2. Mengirim kredensial ke `POST /api/login` dengan cookie/session.
3. Mengarahkan pengguna yang berhasil login ke `/overview`.
4. Menampilkan validasi email dan kata sandi, pesan error server, dan status loading.
5. Menyediakan toggle tampil/sembunyi kata sandi dan opsi remember.
6. Route terlindungi memeriksa sesi melalui `GET /api/me`.

Jangan menghapus atau mengganti alur autentikasi saat mengubah tampilan tanpa meninjau backend dan router terkait.

## Cara melanjutkan di sesi baru

1. Baca dokumen ini, lalu periksa struktur aktual di `mini-simrs`.
2. Baca file sumber yang akan diubah terlebih dahulu. Jangan mengandalkan rangkuman ini untuk detail kode yang mungkin sudah berubah.
3. Pertahankan dua aplikasi dan lokasi backend yang telah disepakati.
4. Untuk perubahan UI login, cocokkan hasil aktual dengan gambar referensi dan palet pastel di atas. Jangan menyimpulkan bahwa implementasi sudah tepat hanya karena build berhasil.
5. Jalankan diagnostics dan build yang sesuai setelah perubahan.
6. Jangan mengubah `prima`; gunakan hanya sebagai referensi baca jika memang dibutuhkan.

## Keputusan yang masih terbuka

- Detail pemisahan dan kontrak data antar modul SIMRS serta *core entities* bersama.
- Definisi operasional "status online/offline" pada `monitoring-simrs` tanpa mekanisme *heartbeat* periodik (apakah berupa mode konektivitas instalasi atau status *last-seen* pasif saat aktivasi/claim).
- Skema RBAC (daftar peran & izin) untuk operator internal `monitoring-simrs`, serta daftar hak akses, peran, dan audit trail medis di `simrs-client`.
- Detail kriptografi protokol aktivasi (`monitoring-simrs` ↔ `simrs-client`): format *request code* dari `simrs-client` (termasuk laporan saldo terakhir saat offline), format *signed secret data* (Ed25519) vs *direct claim link*, serta mekanisme *anti-replay*.
- Aturan presisi model saldo vs kontrak bulanan: mekanisme idempotensi saat pengisian/revisi/addendum SOAP, perilaku pada kasus batal/multi-poli, serta ada/tidaknya *grace quota* atau peringatan sebelum cetak terkunci.
- Arsitektur sistem cetak (`simrs-client`) yang akan dikunci (PDF backend, direct thermal/ESC-POS untuk kiosk & etiket farmasi, serta proteksi agar tidak mudah di-bypass via browser print).
- Strategi integrasi lanjutan (SATUSEHAT & BPJS) setelah seluruh alur layanan dasar stabil.
- Strategi deployment, backup, observability, dan pemulihan gangguan.
- Detail desain final dan validasi visual lintas ukuran layar untuk seluruh aplikasi.
