# Panduan Palet Warna & Sistem Desain UI (`mini-simrs`)

Dokumen ini menjadi sumber kebenaran tunggal (*single source of truth*) untuk palet warna, tipografi, token semantik, dan pola tata letak seluruh aplikasi di `mini-simrs` (`monitoring-simrs`, `simrs-client`, serta plugin `kiosk`, `display`, dan `floorplan`).

Referensi utama:

- **Palet & Atmosfer Visual**: *Medica UI Kit* (palet 6 pastel lembut di atas kanvas terang sejuk `#EDF6FC` / `#FFFFFF`, dengan dukungan varian gelap `#0F1E2E`).
- **Pola Struktur Halaman & Operasional**: diadaptasi dan disempurnakan dari `D:\kantor\development\ID-Grow\worklist\src\features\hris` (header halaman terpadu, banner konteks, kartu ringkasan/navigasi berikon pastel, tab bar segmented, toolbar pencarian, tabel beravatar inisial, dan modal form terpisah agar area tabel selalu lapang).

---

## 1. Palet Warna Inti (Dari Referensi Gambar)

### A. 6 Warna Aksen Pastel Utama

| Token | Hex | Nama | Makna Semantik & Penggunaan di SIMRS |
| :--- | :--- | :--- | :--- |
| `--pastel-blue` | `#BCE3FF` | Sky Blue | Aksen utama klinis, Konsultasi / Rawat Jalan, informasi aktif, fokus input |
| `--pastel-mint` | `#C4F4E4` | Mint | Status sukses/aktif/lunas, Farmasi, Inventaris aman, *Print Gate* aktif |
| `--pastel-lavender` | `#D8D4FE` | Lavender | HRIS, Jadwal Praktik Dokter, Ruangan, Shift, penugasan staf |
| `--pastel-pink` | `#FFD0E1` | Soft Pink | Vital Signs / Asesmen Awal, peringatan alergi/ED kedaluwarsa, *Print Lock*, pembatalan |
| `--pastel-yellow` | `#F6F2A9` | Soft Yellow | Status menunggu (*waiting/pending*), antrean, *near-expired* ≤90 hari, verifikasi tertunda |
| `--pastel-peach` | `#FEE1C5` | Soft Peach | Billing & Kasir, Asuransi/Penjamin, tindakan medis & penunjang |

> **Aturan Kontras Wajib (WCAG AA)**:
> Keenam warna pastel di atas adalah warna **permukaan ringan** (*badge*, latar ikon, *soft banner*, kartu kategori), **bukan** warna untuk teks putih maupun tombol utama berlatar terang. Teks di atas badge pastel wajib memakai tinta gelap (`#162F44` atau warna aksen gelap pasangannya).

### B. Kanvas, Permukaan & Tinta — Mode Terang (*Default Workstation Klinis*)

| Token | Hex | Penggunaan |
| :--- | :--- | :--- |
| `--bg-canvas` | `#EDF6FC` | Latar utama halaman (*airy ice-blue*, menjaga mata tidak cepat lelah) |
| `--bg-surface` | `#FAFDFF` | Kartu utama, panel tabel, modal dialog, form (putih lembut anti-silau) |
| `--bg-subtle` | `#F2F8FC` | Header tabel, baris *hover*, area sekunder, latar *disabled* ringan |
| `--border-soft` | `#DCE8F2` | Garis pemisah kartu, tabel, dan input |
| `--border-focus` | `#5D91B4` | Garis fokus input aktif |
| `--ink-primary` | `#18384F` | Judul, teks utama, angka KPI |
| `--ink-secondary` | `#4E6B80` | Label form, subjudul, deskripsi |
| `--ink-muted` | `#7A94A6` | Placeholder, keterangan waktu, meta kecil |
| `--brand-navy` | `#18384F` | Tombol aksi utama (*Primary CTA*), sidebar aktif / item terpilih |
| `--brand-accent` | `#356F92` | Tautan, teks penekanan (*highlight*), ikon aktif |

### C. Kanvas & Permukaan — Mode Gelap (*Opsional / Monitoring & Display*)

Mengikuti bagian tengah referensi *Medica UI Kit* (*Categories*):

| Token | Hex | Penggunaan |
| :--- | :--- | :--- |
| `--dark-canvas` | `#0F1E2E` | Latar utama mode gelap (portal operator / layar display malam) |
| `--dark-surface` | `#172A3E` | Kartu kategori & panel data mode gelap |
| `--dark-border` | `#243D56` | Garis pemisah kartu pada mode gelap |
| `--dark-ink` | `#EEF5FB` | Teks utama mode gelap |
| `--dark-muted` | `#96B0C6` | Teks sekunder mode gelap |

*(Pada mode gelap, ikon tetap memakai lingkaran/squircle berlatar 6 warna pastel dengan ikon gelap `#18384F` di dalamnya agar kontras dan konsisten dengan gambar referensi).*

### D. Pasangan Warna Teks Gelap untuk Badge Status Pastel

| Status | Latar Badge | Teks Badge | Border |
| :--- | :--- | :--- | :--- |
| Sukses / Aktif / Lunas | `#DCF8EE` | `#14533C` | `#A9E8D1` |
| Info / Konsultasi / Proses | `#E2F2FF` | `#15466B` | `#BCE3FF` |
| Jadwal / HRIS / Racikan | `#ECEAFF` | `#362D7A` | `#D8D4FE` |
| Peringatan / Menunggu / Pending | `#FBF8CC` | `#5C5108` | `#EAE38A` |
| Billing / Penjamin / Tindakan | `#FFF0E0` | `#6E3B12` | `#FEE1C5` |
| Kritis / Alergi / Kedaluwarsa / Locked | `#FFE4EE` | `#7A1D3D` | `#FFB8D2` |

---

## 2. Tipografi & Geometri Komponen

- **Font Utama (UI)**: `'Plus Jakarta Sans'`, `'DM Sans'`, `sans-serif` (karakter geometris bersih setara *Gilroy* pada gambar referensi).
- **Font Monospace (Data Medis & Kode)**: `'IBM Plex Mono'`, `monospace` — wajib untuk **No. RM**, **Nomor Antrean**, **Kode Obat/SKU**, **No. Invoice**, **Jam Praktik**, dan **Nominal Rupiah** (`tabular-nums`).
- **Ikon Vektor**: `lucide-vue-next` (MIT open-source, sama dengan `worklist`), dibungkus *squircle*/*circle* berlatar 6 warna pastel.
- **Radius Sudut (*Border Radius*)**:
  - Kartu besar & Modal: `16px` (menggantikan sudut tajam `rounded-none`/`rounded-sm` yang kaku pada referensi lama `worklist`, agar selaras dengan kartu lembut *Medica UI Kit*).
  - Tab bar & Tombol: `10px`; Input (`HisTextField`, `HisTextArea`, `HisSelect`): `6px` (`rounded-md`).
  - Badge status & Pill: `9999px` (*pill*) atau `8px` (*squircle* ikon).
- **Bayangan (*Elevation*)**: halus dan bernapas (`0 12px 32px rgba(24, 56, 79, 0.06)`), bukan *drop-shadow* hitam pekat.

---

## 3. Pola Desain Halaman (Adaptasi & Penyempurnaan `worklist/src/features/hris`)

Agar seluruh modul `simrs-client` dan `monitoring-simrs` rapi dan konsisten, setiap halaman mengikuti kerangka standar berikut:

1. **Shell Navigasi Terpadu**
   - Sidebar terang-bersih atau *navy* lembut (konsisten dengan pilihan tema), menampilkan identitas faskes/produk, menu berikon kategori dengan sentuhan pastel saat aktif, serta profil staf & status *Print Gate*.
2. **Header Konteks + Banner Ringkas** *(seperti `SchedulingDashboardView.vue` di `worklist`)*
   - Judul halaman + subjudul singkat + tombol aksi utama (`+ Tambah ...`) di kanan atas.
   - 1 baris kartu statistik ringkas (*KPI / Quick Metrics*) maksimal 4 kartu menggunakan ikon *squircle* pastel.
3. **Tab Bar Segmented + Toolbar Pencarian** *(seperti `SchedulingView.vue` di `worklist`)*
   - Tab berada dalam wadah putih terbungkus (*segmented control*).
   - Input pencarian dan tombol *refresh* diletakkan sejajar di sebelah tab agar tabel dapat langsung dibaca di layar pertama.
4. **Form Aksi dalam Modal Dialog Single-Column (`480px`) + Group Pop-up** *(mengikuti `RegistrasiPasienForm.vue`, `RmeForm.vue` & `DialogContent.vue` di `worklist`)*
   - Halaman utama berfokus pada **tabel kerja & status antrean/kunjungan**.
   - Semua modal dialog formulir (`AppModal`) menggunakan tata letak **1 kolom (`max-width: 480px`)** dengan tombol aksi footer berimbang (`Batal` | `Simpan`).
   - Form yang memiliki banyak field dibagi menjadi **Group Card / Input Klikable (`HisGroupField`)**: saat kosong tampil seperti baris input yang dapat diklik untuk membuka **pop-up group bertingkat**, dan saat terisi berubah menjadi **kartu ringkasan dapat dilipat (`SummarySection`)** lengkap dengan tombol **Edit Detail**.
   - **Larangan**: dilarang memakai `window.alert()`, `window.confirm()`, atau `window.prompt()` bawaan browser untuk konfirmasi/input bisnis; gunakan dialog konfirmasi bergaya sistem desain.
5. **Tabel Kerja Beridentitas Jelas** *(seperti `RosterTable.vue` di `worklist`)*
   - Avatar inisial bulat pastel untuk nama pasien/pegawai.
   - Tipografi 2 baris per sel utama (Judul tebal + meta monospace kecil di bawahnya).
   - Kolom aksi ringkas di kanan dengan tombol sekunder bersih.
6. **Konsep Input HIS (`simrs-client/src/components/ui`) — Rencana Base Design**
   - **Rencana Style Aktif Saat Ini (2 Opsi Terpilih)**:
     - **Opsi 0 — Static Top Label + Clean White Box (Aktif Default di `simrs-client`)**: label statis jelas di atas kontainer (`12px`, `--ink-secondary`), wadah ber-radius `6px` (`rounded-md`) berlatar putih bersih (`#FFFFFF`) dengan border `#C5D7E6` saat istirahat (sedangkan `#F1F6FA` khusus untuk state *disabled*), dan berubah menjadi border `#356F92` + *focus ring* pastel biru (`rgba(188, 227, 255, 0.5)`) saat fokus. Ikon menyatu langsung dengan latar input (tanpa kotak *squircle* terpisah) dan toggle sandi memakai ikon `Eye` / `EyeOff` yang aksesibel via keyboard.
     - **Opsi 2 — Outlined Notch Label (Rencana Alternatif / Kandidat)**: kontainer putih ber-border `1.5px` dengan label melayang memotong garis border atas (*notch*) saat fokus/terisi; disiapkan sebagai opsi hemat ruang vertikal untuk modal form klinis panjang.
   - **Legacy / Opt-in (`variant="underline"`)**: pola garis bawah beranimasi tetap tersedia secara opt-in, namun tidak lagi menjadi default `simrs-client`.
   - **Aksi & Validasi Standar**: tombol bersihkan cepat (`×`) saat terisi, teks panduan dinamis (`guideText`), pesan error (`errorText`) dengan aksen `--his-error` (`#BE2B55`), serta **HIS Checkbox (`HisCheckbox`)** pengganti checkbox bawaan browser.
   - Aksen fokus diselaraskan dengan palet Medica (`#356F92` pada Light Mode `simrs-client`, `#BCE3FF` pada Dark Mode `monitoring-simrs`).

---

## 4. Pemetaan Penerapan per Produk

- **`monitoring-simrs`**:
  - Login tetap mempertahankan gaya pastel *Medica UI Kit* ([LoginView.vue](file:///D:/kantor/development/ID-Grow/DevLab/mini-simrs/monitoring-simrs/src/views/LoginView.vue)).
  - Dashboard operator & manajemen aktivasi menggunakan **Mode Gelap (`--dark-canvas` `#0F1E2E` + `--dark-surface` `#172A3E`)** seperti bagian *Categories* pada referensi gambar, dengan ikon pastel 6 warna untuk metrik & status.
- **`simrs-client` (Workstation Klinis: HRIS, Antrian, Rajal, Layanan, Farmasi, Inventaris, Billing, Lisensi)**:
  - Menggunakan **Mode Terang (`#EDF6FC` + `#FFFFFF`)** sebagai standar klinis agar pembacaan rekam medis, dosis obat, dan angka billing maksimal kejelasannya.
- **Plugins (`kiosk`, `display`, `floorplan`)**:
  - **Kiosk**: latar `#EDF6FC`, tombol kategori besar berbentuk kartu putih berikon pastel (`#BCE3FF` Konsultasi, `#C4F4E4` Farmasi, `#D8D4FE` Antrean Umum, `#FEE1C5` Penunjang).
  - **Display Ruang Tunggu**: kontras tinggi (mode gelap `#0F1E2E` atau terang `#EDF6FC`) dengan nomor panggilan besar yang terbaca dari jarak jauh.
  - **Floorplan**: peta denah bersih dengan kode warna pastel per zona layanan.
