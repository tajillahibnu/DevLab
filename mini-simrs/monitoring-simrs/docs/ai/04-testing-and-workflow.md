# 04 — Verifikasi & Alur Kerja Pengembangan (`monitoring-simrs`)

## 1. Perintah Verifikasi Backend
Jalankan dari `D:\kantor\development\ID-Grow\DevLab\mini-simrs\monitoring-simrs\static\server`:
```sh
php artisan migrate:fresh --seed
php artisan test
```

## 2. Perintah Verifikasi Frontend
Jalankan dari `D:\kantor\development\ID-Grow\DevLab\mini-simrs\monitoring-simrs`:
```sh
npm run build
```

## 3. Checklist Sebelum Mengakhiri Tugas
1. Apakah perubahan tetap menjaga independensi modul dan keseragaman `Template` dengan `simrs-client`?
2. Apakah UI mengikuti pola global `AppHeader` (`useHeaderSearch` + `useHeaderCreateActions`) dan class CSS resmi `src/style.css`?
3. Apakah dokumen klasifikasi di `docs/ai/` (dan indeks `AGENTS.md` jika ada file baru) sudah diperbarui?
