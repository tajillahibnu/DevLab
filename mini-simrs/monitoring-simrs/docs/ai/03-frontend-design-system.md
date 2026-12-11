# 03 — Frontend & Sistem Desain UI (`monitoring-simrs`)

## 1. Aturan Global `AppHeader` (Search & `+ Tambah`)
Seluruh halaman fitur di `src/features/*` **wajib** memakai pola global `AppHeader`:
* **Search**: Daftarkan melalui `useHeaderSearch('Placeholder...')` dari `src/lib/headerSearch.ts`.
  * **Dilarang** membuat input search duplikat di area konten tabel.
* **Tombol `+ Tambah`**: Daftarkan melalui `useHeaderCreateActions(() => [...])` dari `src/lib/headerActions.ts`.
  * **Dilarang** menaruh tombol `+ Tambah` duplikat di dalam `.hero-banner` (`.hero-banner` hanya untuk aksi sekunder seperti **Segarkan**).

## 2. Class CSS Resmi (`src/style.css`)
Pastikan setiap view hanya memakai class yang terdefinisi di `src/style.css` proyek ini (`.page-stack`, `.hero-banner`, `.tab-toolbar`, `.segmented-tabs`, `.panel-card`, `.data-table`, `.pill-badge`, `.row-actions`), dan selalu cek `src/style.css` sebelum menyalin komponen antar proyek.

## 3. Tampilan Data Hierarkis
Untuk data bertingkat seperti direktori/menu, tampilkan secara hierarkis (**Kategori → Folder → Item** berdasarkan `parent_id` lalu `order_num`), bukan list flat yang mengacak urutan parent-child.
