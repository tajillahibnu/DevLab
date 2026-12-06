# Panduan mini-simrs

Panduan ini menjelaskan struktur repo, kebutuhan perangkat, instalasi, build, dan cara menjalankan `monitoring-simrs` serta `simrs-client` di Windows.

## Struktur proyek

```text
mini-simrs/
├── monitoring-simrs/
│   ├── src/                     # Frontend Vue monitoring
│   ├── static/server/           # Backend Laravel monitoring
│   ├── vite.frontend.config.js
│   └── package.json
└── simrs-client/
    ├── src/                     # Frontend Vue utama SIMRS
    ├── plugins/                 # Frontend dengan build terpisah
    │   ├── floorplan/
    │   ├── kiosk/
    │   └── display/
    ├── static/server/           # Satu backend Laravel SIMRS
    ├── vite.frontend.config.js
    └── package.json
```

`monitoring-simrs` dan `simrs-client` adalah dua produk mandiri. Masing-masing mempunyai dependency dan backend Laravel sendiri. Plugin `floorplan`, `kiosk`, dan `display` adalah frontend khusus di dalam produk SIMRS. Semuanya memakai backend `simrs-client/static/server`.

Laravel adalah backend. Vue/Vite adalah frontend. Keduanya berada dalam satu produk, tetapi memiliki proses install dan run masing-masing. Saat ini hasil build Vue belum disajikan oleh route Laravel secara otomatis.

## Perangkat yang dibutuhkan

Pasang dan pastikan command berikut tersedia di PowerShell:

- PHP 8.3 atau lebih baru, dengan extension yang dibutuhkan Laravel seperti `fileinfo`, `mbstring`, `openssl`, `pdo`, `pdo_sqlite`, `sqlite3`, `tokenizer`, dan `xml`.
- Composer 2.
- Node.js versi yang mendukung Vite 8, disarankan Node.js 22.12 atau lebih baru, beserta npm.
- Git, bila repo akan dikelola dengan Git.

Periksa instalasi:

```powershell
php -v
composer --version
node --version
npm --version
```

## Instalasi pertama

Buka PowerShell di folder produk. Jalankan langkah berikut untuk setiap produk yang akan dipakai.

### Backend monitoring

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-simrs\monitoring-simrs\static\server
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
```

### Frontend monitoring

Buka terminal kedua:

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-simrs\monitoring-simrs
npm install
npm run build
```

### Backend SIMRS

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-simrs\simrs-client\static\server
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
```

### Frontend SIMRS dan plugin

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-simrs\simrs-client
npm install
npm run build
npm run build:plugins
```

Perintah `Copy-Item .env.example .env` hanya dijalankan jika `.env` belum ada. File `.env` lokal tidak perlu ditimpa saat instalasi berikutnya.

## Menjalankan aplikasi saat development

Jalankan backend dan frontend di terminal terpisah. Kedua aplikasi dapat berjalan bersamaan.

### Monitoring

Terminal 1, backend Laravel:

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-simrs\monitoring-simrs\static\server
php artisan serve --host 127.0.0.1 --port 8001
```

Terminal 2, frontend Vue:

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-simrs\monitoring-simrs
npm run dev -- --host 127.0.0.1 --port 5174
```

### SIMRS

Terminal 3, backend Laravel:

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-simrs\simrs-client\static\server
php artisan serve --host 127.0.0.1 --port 8000
```

Terminal 4, frontend utama:

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-simrs\simrs-client
npm run dev -- --host 127.0.0.1 --port 5173
```

Buka URL Vite yang ditampilkan di terminal. Port backend dan frontend sengaja dibedakan agar kedua produk dapat hidup bersamaan.

## Menjalankan plugin

Setiap plugin adalah workspace npm dan memiliki server Vite tersendiri. Jalankan dari `simrs-client`:

```powershell
npm run dev:floorplan
npm run dev:kiosk
npm run dev:display
```

Untuk membuka plugin bersamaan, jalankan tiap command pada terminal berbeda. Vite akan menampilkan URL lokalnya. Plugin saat ini masih frontend; integrasi autentikasi dan pemanggilan API perlu disambungkan sesuai kontrak backend saat fitur tersebut dikembangkan.

## Build untuk distribusi

Monitoring:

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-simrs\monitoring-simrs
npm run build
```

Hasil build berada di:

```text
monitoring-simrs/dist/monitoring-simrs/
```

SIMRS utama dan semua plugin:

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-simrs\simrs-client
npm run build
npm run build:plugins
```

Hasil build berada di:

```text
simrs-client/dist/simrs-client/
simrs-client/dist/floorplan/
simrs-client/dist/kiosk/
simrs-client/dist/display/
```

Folder `dist` adalah output build. Jangan mengedit file di dalamnya; ubah source di `src` atau `plugins/<nama>/src`, lalu build ulang.

## Test backend

Jalankan dari folder backend terkait:

```powershell
php artisan test
```

Contoh untuk SIMRS:

```powershell
cd D:\kantor\development\ID-Grow\DevLab\mini-simrs\simrs-client\static\server
php artisan test
```

## Konfigurasi lokal

Atur konfigurasi backend pada file `.env` di folder `static/server`. File itu berisi konfigurasi lokal dan tidak boleh dibagikan ke publik.

SQLite dapat dipakai untuk development lokal. Periksa nilai `DB_CONNECTION` dan `DB_DATABASE` pada `.env`. Setelah mengubah konfigurasi database, jalankan:

```powershell
php artisan config:clear
php artisan migrate
```

Alamat API frontend diatur pada konfigurasi source frontend. Periksa konfigurasi tersebut sebelum menghubungkan frontend ke backend lokal. Jangan memasukkan secret backend ke source Vue karena nilai frontend dapat dibaca pengguna.

## Troubleshooting

### `php`, `composer`, atau `npm` tidak ditemukan

Pastikan perangkat terkait sudah dipasang dan folder executable telah masuk ke `PATH`. Tutup lalu buka PowerShell kembali setelah mengubah `PATH`.

### Dependensi PHP gagal dipasang

Periksa versi PHP dan extension yang disebut pada bagian kebutuhan. Jalankan `composer install` dari `static/server`, bukan dari root produk.

### Error key aplikasi

Dari folder backend terkait, jalankan:

```powershell
php artisan key:generate
```

### Perubahan migrasi tidak tampak

Pastikan terminal berada di backend yang benar dan `.env` menunjuk ke database yang dimaksud. Lalu jalankan:

```powershell
php artisan migrate:status
php artisan migrate
```

### Port sudah digunakan

Pilih port kosong untuk `php artisan serve` atau Vite, lalu buka URL yang ditampilkan. Jika port frontend berubah, sesuaikan juga konfigurasi API/CORS yang digunakan.

### Tampilan frontend tidak berubah setelah build

Saat development, gunakan `npm run dev`. Untuk distribusi, jalankan build dari root produk dan sajikan folder output `dist` melalui host yang ditentukan deployment.

## Status saat ini

Frontend utama, plugin, dan backend Laravel tersedia dalam struktur yang dijelaskan. Backend dan frontend dapat dijalankan secara terpisah untuk development. Integrasi deployment agar Laravel menyajikan hasil build Vue, serta konfigurasi Electron dan Docker, belum termasuk panduan ini karena belum disiapkan di repo.
