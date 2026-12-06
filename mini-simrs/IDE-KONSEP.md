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

SIMRS dirancang sebagai produk yang dapat ditawarkan ke rumah sakit lain. Setiap rumah sakit dapat memiliki tenant dan konfigurasi sendiri. Skema komersial yang dibahas mencakup lisensi atau saldo, tetapi aturan harga, masa aktif, batas pemakaian, dan mekanisme penagihan belum ditetapkan.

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
- Jangan menganggap kebutuhan lisensi/saldo sudah selesai dirancang; model bisnisnya masih perlu dirinci.

## Arah UI Monitoring SIMRS

Halaman login Monitoring SIMRS mengikuti komposisi referensi portal pada gambar yang diberikan pengguna:

- Halaman memakai area viewport penuh.
- Informasi identitas, headline, dan indikator kepercayaan berada di sisi kiri.
- Form login tampil pada panel terang di sisi kanan.
- Latar belakang terasa ringan dan lapang, dengan dekorasi geometris kecil.
- Gunakan palet pastel dari referensi style guide:
  - Biru muda: `#BCE3FF`
  - Mint: `#C4F4E4`
  - Lavender: `#D8D4FE`
  - Merah muda: `#FFD0E1`
  - Kuning pucat: `#F6F2A9`
  - Peach: `#FEE1C5`
- Teks utama menggunakan warna gelap yang mudah dibaca. Aksen perlu dibatasi agar antarmuka tetap tenang dan sesuai konteks rumah sakit.
- Hindari dominasi warna jingga terang dari contoh portal pada screenshot laptop. Gunakan komposisi dan hierarki layout referensi, dengan warna pastel yang ditentukan.
- Pada layar kecil, susun konten dan form secara vertikal tanpa menghilangkan keterbacaan.

Implementasi saat ini berada di `monitoring-simrs/src/views/LoginView.vue` dan `monitoring-simrs/src/style.css`. Periksa keadaan file yang terbaru sebelum mengubahnya, karena sesi sebelumnya sudah melakukan beberapa iterasi desain.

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

- Detail pemisahan dan kontrak data antar modul SIMRS.
- Strategi isolasi tenant pada database dan API.
- Model lisensi atau saldo, termasuk siklus tagihan dan penegakan akses.
- Daftar hak akses, peran, dan batas akses operasional tiap rumah sakit.
- Strategi deployment, backup, observability, dan pemulihan gangguan.
- Detail desain final dan validasi visual lintas ukuran layar untuk seluruh aplikasi.
