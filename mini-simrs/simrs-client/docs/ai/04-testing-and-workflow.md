# 04 — Verifikasi & Alur Kerja Pengembangan (`simrs-client`)

## 1. Perintah Verifikasi Backend
Jalankan dari `D:\kantor\development\ID-Grow\DevLab\mini-simrs\simrs-client\static\server`:
```sh
php artisan migrate:fresh --seed
php artisan test
```
* Memastikan seluruh migration `Template` + modul berjalan berurutan tanpa error FK lintas-modul.
* Memastikan `Template\RoleSeeder`, `Template\MenuSeeder`, `Template\UserSeeder`, dan seeder modul ter-seed bersih.
* Memastikan seluruh feature & unit test lolos.

## 2. Perintah Verifikasi Frontend
Jalankan dari `D:\kantor\development\ID-Grow\DevLab\mini-simrs\simrs-client`:
```sh
npm run build
```
* Memastikan kompilasi TypeScript dan Vite bundle (`dist/simrs-client/`) selesai tanpa error.

## 3. Checklist Sebelum Mengakhiri Tugas
1. Apakah perubahan tetap menjaga independensi modul (tidak ada hard-FK atau hardcode modul di `Template`)?
2. Apakah UI mengikuti pola global `AppHeader` (`useHeaderSearch` + `useHeaderCreateActions`) dan class CSS resmi `src/style.css`?
3. Apakah dokumen di `docs/ai/` (dan indeks `AGENTS.md` jika ada dokumen baru) sudah diperbarui jika ada perubahan arsitektur, modul, atau pola UI?
