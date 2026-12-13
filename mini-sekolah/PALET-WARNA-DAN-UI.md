# Panduan Palet Warna & Sistem Desain UI (`mini-sekolah`)

Dokumen ini menjadi *single source of truth* untuk palet warna, tipografi, token semantik, dan pola tata letak seluruh aplikasi di `mini-sekolah` (`monitoring-sekolah`, `sekolah-client`, serta plugin `website-sekolah`, `ujian-sd`, dan `ujian-smp`), mengadopsi sistem desain *Medica UI Kit* + pola operasional terpadu dari `mini-simrs`.

---

## 1. Palet Warna Inti

### A. 6 Warna Aksen Pastel Utama

| Token | Hex | Nama | Makna Semantik & Penggunaan di Sistem Sekolah |
| :--- | :--- | :--- | :--- |
| `--pastel-blue` | `#BCE3FF` | Sky Blue | Akademik & KBM, Data Kelas/Mapel, informasi aktif, fokus input |
| `--pastel-mint` | `#C4F4E4` | Mint | Status aktif/lulus/lunas SPP, Sarpras & Perpustakaan aman, *Print Gate* aktif |
| `--pastel-lavender` | `#D8D4FE` | Lavender | HRIS Guru & Tendik, Jadwal Mengajar, Ruangan, RBAC & Manajemen Akses |
| `--pastel-pink` | `#FFD0E1` | Soft Pink | Catatan BK/Peringatan, ketidakhadiran/tunggakan, *Print Lock*, pembatalan |
| `--pastel-yellow` | `#F6F2A9` | Soft Yellow | Antrean TU/PPDB menunggu (*waiting/pending*), buku/aset menipis, verifikasi tertunda |
| `--pastel-peach` | `#FEE1C5` | Soft Peach | Keuangan & SPP, Sumber Dana/BOS/Beasiswa, Layanan Surat & Ujian |

> **Aturan Kontras Wajib (WCAG AA)**:
> Keenam warna pastel adalah warna permukaan ringan (*badge*, latar ikon, *soft banner*). Teks di atasnya wajib memakai tinta gelap (`#18384F` atau aksen gelap pasangannya).

### B. Kanvas, Permukaan & Tinta — Mode Terang (*Default Workstation Sekolah & Control Plane*)

| Token | Hex | Penggunaan |
| :--- | :--- | :--- |
| `--bg-canvas` | `#EDF6FC` | Latar utama halaman (*airy ice-blue*) |
| `--bg-surface` | `#FAFDFF` | Kartu utama, panel tabel, modal dialog, form |
| `--bg-subtle` | `#F2F8FC` | Header tabel, baris *hover*, area sekunder |
| `--border-soft` | `#DCE8F2` | Garis pemisah kartu, tabel, dan input |
| `--border-focus` | `#5D91B4` | Garis fokus input aktif |
| `--ink-primary` | `#18384F` | Judul, teks utama, angka KPI |
| `--ink-secondary` | `#4E6B80` | Label form, subjudul, deskripsi |
| `--ink-muted` | `#7A94A6` | Placeholder, keterangan waktu, meta kecil |
| `--brand-navy` | `#18384F` | Tombol aksi utama (*Primary CTA*), item terpilih |
| `--brand-accent` | `#356F92` | Tautan, teks penekanan, ikon aktif |

---

## 2. Tipografi & Geometri Komponen

- **Font Utama (UI)**: `'Plus Jakarta Sans'`, `'DM Sans'`, `sans-serif`.
- **Font Monospace (Data Sekolah & Kode)**: `'IBM Plex Mono'`, `monospace` — wajib untuk **NISN/NIS**, **NIP/NUPTK**, **Nomor Antrean**, **Kode Mapel/Kelas**, **Kode Inventaris/ISBN**, **No. Tagihan SPP**, **Jam Mengajar**, dan **Nominal Rupiah** (`tabular-nums`).
- **Ikon Vektor**: `lucide-vue-next`, dibungkus *squircle*/*circle* berlatar 6 warna pastel.
- **Radius Sudut**:
  - Kartu besar & Modal: `16px` (`AppModal`)
  - Tab bar & Tombol: `10px` (`6px` pada shell & input boxed)
  - Badge status & Pill: `9999px` (*pill*) atau `8px` (*squircle* ikon).

---

## 3. Pola Desain Halaman Standar

1. **Shell Navigasi Terpadu (`AppHeader` + `SidebarNav` + `PageHeader`)**:
   - Search global via `useHeaderSearch(...)` dan tombol `+ Tambah` global via `useHeaderCreateActions(...)`.
   - Widget ringkasan via `useHeaderWidgets(...)` pada `RightWidgetDrawer`.
   - Tidak boleh ada search input atau tombol `+ Tambah` duplikat di dalam area tabel.
2. **Hero Banner**: hanya digunakan pada halaman ringkasan/overview (`OverviewView.vue`), tidak pada halaman fitur operasional.
3. **Toolbar Segmented & Refresh Icon-Only**: `.toolbar-row` berisi `.tab-bar` di kiri dan tombol `RefreshCw` icon-only di kanan.
4. **Form dalam Modal Dialog Single-Column (`480px`) + Nested Group Popup (`AppFormModal` + `AppGroupField`)**:
   - Dilarang memakai `window.alert()`, `window.confirm()`, atau `window.prompt()`; gunakan modal konfirmasi bergaya sistem desain.
5. **Tabel Desktop Separated Row Cards (`.tbl-card` + `.tbl-scroll-box`) & Mobile Card List (`.m-card-list`)** dengan `useInfiniteSlice`.
