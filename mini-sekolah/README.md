# Panduan mini-sekolah

Panduan ini menjelaskan struktur repo, kebutuhan perangkat, instalasi, build, dan cara menjalankan `monitoring-sekolah` serta `sekolah-client` di Windows.

## Struktur proyek

```text
mini-sekolah/
├── monitoring-sekolah/
│   ├── src/                     # Frontend Vue monitoring & control plane
│   ├── static/server/           # Backend Laravel monitoring
│   ├── vite.frontend.config.js
│   └── package.json
└── sekolah-client/
    ├── src/                     # Frontend Vue utama Sekolah Client
    ├── plugins/                 # Frontend dengan build terpisah
    │   ├── website-sekolah/     # Website Profil Sekolah & PPDB Online
    │   ├── ujian-sd/            # Ujian Online Ramah Anak SD / MI
    │   └── ujian-smp/           # Portal Ujian Online SMP / MTs (CBT)
    ├── static/server/           # Satu backend Laravel Sekolah Client
    ├── vite.frontend.config.js
    └── package.json
```

`monitoring-sekolah` dan `sekolah-client` adalah dua produk mandiri. Masing-masing mempunyai dependency dan backend Laravel sendiri. Plugin `floorplan`, `kiosk`, dan `display` adalah frontend khusus di dalam produk `sekolah-client`. Semuanya memakai backend `sekolah-client/static/server`.

## Perangkat yang dibutuhkan

- PHP 8.3 atau lebih baru (`fileinfo`, `mbstring`, `openssl`, `pdo`, `pdo_sqlite`, `sqlite3`, `tokenizer`, `xml`).
- Composer 2.
- Node.js 22+ beserta npm.

## Instalasi pertama

### 1. Backend & Frontend Monitoring (`monitoring-sekolah`)

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-sekolah\monitoring-sekolah\static\server
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed

cd D:\kantor\development\ID-Grow\DevLab\mini-sekolah\monitoring-sekolah
npm install
npm run build
```

### 2. Backend & Frontend Sekolah Client (`sekolah-client`)

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-sekolah\sekolah-client\static\server
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed

cd D:\kantor\development\ID-Grow\DevLab\mini-sekolah\sekolah-client
npm install
npm run build
npm run build:plugins
```

## Menjalankan aplikasi saat development

### Monitoring Sekolah (Backend `:8001`, Frontend `:5174`)

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-sekolah\monitoring-sekolah
npm run dev:all
```

### Sekolah Client + Plugins (Backend `:8000`, Frontend `:5173`, Website Profil Sekolah `:5176`, Ujian SD/MI `:5177`, Ujian SMP/MTs `:5178`)

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-sekolah\sekolah-client
npm run dev:all
```

## Test backend

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-sekolah\monitoring-sekolah\static\server
php artisan test

cd D:\kantor\development\ID-Grow\DevLab\mini-sekolah\sekolah-client\static\server
php artisan test
```
