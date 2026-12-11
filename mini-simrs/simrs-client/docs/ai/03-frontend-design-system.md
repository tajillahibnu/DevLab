# 03 — Frontend & Sistem Desain UI (`simrs-client`)

## 1. Aturan Global `AppHeader` (Search & `+ Tambah`)
Seluruh halaman fitur di `src/features/*` **wajib** memakai pola global `AppHeader`:
* **Search**: Daftarkan melalui `useHeaderSearch('Placeholder...')` dari `src/lib/headerSearch.ts`.
  * **Dilarang** membuat input search lokal di dalam `.toolbar-row` atau area konten tabel.
* **Tombol `+ Tambah`**: Daftarkan melalui `useHeaderCreateActions(() => [...])` dari `src/lib/headerActions.ts`.
  * **Dilarang** menaruh tombol `+ Tambah` duplikat di area konten halaman.
* **Hero Banner (`DashboardHeroBanner.vue`)**: Komponen `.hero-banner` (`src/features/dashboard/components/DashboardHeroBanner.vue`) **hanya digunakan pada halaman Dashboard**. Jangan menaruh `.hero-banner` di halaman fitur operasional (`Antrian`, `Rawat Jalan`, `HRIS`, `Manajemen Menu & Role`, dll).
* **Tombol Segarkan / Reload**: Gunakan tombol **icon-only** (`RefreshCw`) di sisi kanan `.toolbar-row` (sejajar `.tab-bar`) agar menghemat ruang vertikal terutama di tampilan mobile.

## 2. Class CSS Resmi (`src/style.css`)
Selalu gunakan class yang terdefinisi di `src/style.css` agar tampilan konsisten dan tidak tampil polos:
* **Layout & Header Halaman**: `.page-stack`, `.hero-banner`, `.row-actions`
* **Toolbar & Tabs**: `.toolbar-row`, `.tab-bar` *(jangan gunakan `.tab-toolbar` atau `.segmented-tabs`)*
* **Card & Header Card**: `.card`, `.card-head`, `.sub` *(jangan gunakan `.panel-card`)*
* **Tabel**: `.tbl`, `.mono`, `<code>` *(jangan gunakan `.data-table`)*
* **Badge & Form Modal**: `.pill-badge` (dengan `data-tone="blue|mint|lavender|pink|yellow|peach"`), `.form-stack`, `.checkbox-grid`, `.checkbox-grid-items`, `.check-chip`, `.modal-footer-split` *(jangan gunakan `.modal-foot`)*

## 3. Tampilan Data Hierarkis
Untuk data bertingkat seperti **Manajemen Menu & Direktori** (`src/features/management/views/RbacManagementView.vue`):
* Susun baris tabel secara **hierarkis (DFS tree)** berdasarkan `parent_id` lalu `order_num` (**Kategori → Folder → Item**), bukan list flat.
* Berikan indentasi visual (`depth * 20px`), ikon cabang (`CornerDownRight`), highlight pada baris kategori, serta badge `module_key`.
* Sembunyikan tombol hapus pada item `is_system` atau `component_key === 'management'`.

## 4. Routing & Registry Komponen Dinamis
* `src/router/componentRegistry.ts` memetakan `menus.component_key` dari backend ke lazy-loaded Vue view (`@/features/.../views/...View.vue`).
* Setiap penambahan `component_key` baru di `modules/<Module>/Menu/module.php` wajib didaftarkan pasangannya di `componentRegistry.ts`.

## 5. Pola Form Terstruktur (HIS `HisGroupField` + Nested Popup)
* Untuk form dengan banyak field (seperti Tambah/Edit Menu, Role, atau Registrasi Staf), **wajib** gunakan `AppFormModal` + `HisGroupField` tanpa inline slot, dengan event `@open` yang membuka nested popup (`AppFormModal` dengan prop `nested` dan `show-back`).
* Modal utama hanya menampilkan ringkasan *label left / value right* per kelompok, dan ketika diklik akan membuka pop-up input khusus untuk bagian tersebut.

## 6. Tabel Scroll-to-Load-More & Mobile Card List
* Pada desktop (`> 640px`), tabel data dibungkus `.tbl-card` + `.tbl-filter-bar` + `.tbl-scroll-box` (sticky header + composable `useInfiniteSlice` untuk memuat data bertahap saat di-scroll), dengan gaya **Separated Row Cards** (`border-collapse: separate; border-spacing: 0 8px;`) ala Worklist/HIS sehingga setiap baris tampil terpisah sebagai kartu putih `rounded-sm`.
* Pada layar mobile (`<= 640px`), tabel `.tbl.tbl-desktop` disembunyikan dan diganti `.m-card-list` (`.m-card`) agar bebas scroll kanan-kiri dan seluruh informasi terbaca vertikal.


