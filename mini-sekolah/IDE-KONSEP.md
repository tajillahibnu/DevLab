# Konsep Project Sistem Manajemen Sekolah (`mini-sekolah`)

## Tujuan dokumen

Dokumen ini merangkum tujuan, keputusan arsitektur, ruang lingkup modul sekolah (SD/SMP/SMA/SMK), mekanisme lisensi/aktivasi, serta arah sistem desain project `mini-sekolah` yang mengadaptasi pola dari `mini-simrs`.

## Arah produk

`mini-sekolah` dirancang sebagai produk digital manajemen sekolah komersial yang dapat dipasang di berbagai sekolah maupun yayasan pendidikan. Setiap sekolah memiliki konfigurasi, data akademik, dan status aktivasi paket masing-masing.

Peran dua aplikasi dalam siklus aktivasi dan komersial:

- **`monitoring-sekolah`**: control plane untuk pengelola produk/vendor (dengan autentikasi & RBAC internal 9 peran: `superadmin`, `admin`, `owner`, `finance`, `marketing`, `software`, `hardware`, `client`, `teknisi`) guna mengelola yayasan/sekolah klien, instalasi server sekolah, paket komersial, verifikasi pembayaran, audit log, dan penerbitan aktivasi bertanda tangan ECDSA P-256 (`ES256`).
  - Mendukung **2 jalur aktivasi**:
    1. **Jalur Offline (Manual Claim)**: `sekolah-client` membuat *request code* identitas instalasi → operator memproses di `monitoring-sekolah` menjadi **token aktivasi ES256 ter-sign** → diinput ke `sekolah-client`. Mode offline khusus memakai paket **kontrak masa berlaku** (bulanan/tahunan).
    2. **Jalur Online (Direct Claim & Sinkronisasi)**: mendukung paket **berbasis saldo** (pemotongan saldo idempoten per siklus finalisasi rapor/layanan akademik resmi) maupun paket **kontrak masa berlaku**.
- **`sekolah-client`**: aplikasi operasional yang dipasang di masing-masing sekolah (on-premise) untuk menjalankan seluruh layanan akademik dan administrasi sekolah, serta menegakkan **Print Gate** (mengunci cetak Rapor, Kartu Pelajar, Surat Keterangan, Tiket Antrean TU, dan Kwitansi SPP bila lisensi tidak aktif atau saldo habis).

## Modul dalam ruang lingkup `sekolah-client`

1. **`Template` (Core)**: RBAC, role, menu dinamis, permission, dan `ModuleRegistry` (tanpa hardcode modul bisnis & tanpa hard-FK lintas modul).
2. **`Auth`**: Autentikasi sesi, CSRF, dan multi-role switcher (`SchoolRbac`).
3. **`Hris` (SDM Guru & Tendik)**: Unit/Jurusan/Bidang, Ruangan (Kelas/Lab/Kantor), Profil Guru & Tendik (NIP/NUPTK/Sertifikasi), Shift, Jadwal Mengajar, Presensi Harian Pegawai.
4. **`Queue` (Layanan TU & PPDB)**: Saluran antrean (Tata Usaha, PPDB, Keuangan/SPP, Bimbingan Konseling), antrean harian, dan reservasi/janji temu wali murid & tamu.
5. **`Academic` (Kesiswaan & Akademik)**: Tahun Ajaran & Semester, Data Siswa (NISN/NIS/Wali Murid), Rombongan Belajar (Kelas & Wali Kelas), Mata Pelajaran, Pertemuan KBM, Penilaian & Rapor, Catatan BK (Prestasi/Konseling), dan Katalog Layanan Surat/Ekstrakurikuler.
6. **`Inventory` (Sarpras & Perpustakaan)**: Aset Sarpras & Koleksi Buku Perpustakaan, Batch/Kondisi/Lokasi Rak, Mutasi Stok & Peminjaman/Pengembalian.
7. **`Billing` (Keuangan & SPP)**: Sumber Dana/Penjamin (Mandiri, BOS, PIP/Beasiswa, Yayasan), Tagihan SPP/Kegiatan/Daftar Ulang, Pembayaran Cicilan & Klaim BOS/Beasiswa.
8. **`License` (Lisensi & Print Gate)**: Konfigurasi instalasi sekolah, aktivasi ES256 offline/online, outbox sinkronisasi, dan gerbang cetak resmi.

## Struktur aplikasi

```text
mini-sekolah/
├── monitoring-sekolah/
│   ├── src/
│   └── static/server/
└── sekolah-client/
    ├── src/
    ├── plugins/
    │   ├── website-sekolah/
    │   ├── ujian-sd/
    │   └── ujian-smp/
    └── static/server/
```

## Prinsip arsitektur

- Pertahankan pemisahan `monitoring-sekolah` dan `sekolah-client`.
- Pertahankan plugin (`website-sekolah` sebagai Website Profil Sekolah, `ujian-sd` untuk Ujian SD/MI, dan `ujian-smp` untuk Ujian SMP/MTs) sebagai frontend terpisah yang mengonsumsi backend `sekolah-client/static/server` melalui endpoint `/api/public/*`.
- Jaga independensi modul di Laravel (`Template` vs modul domain): **dilarang** memakai hard foreign key lintas modul (`->constrained(...)` ke tabel modul lain) maupun hardcode menu bisnis di `Template`.
