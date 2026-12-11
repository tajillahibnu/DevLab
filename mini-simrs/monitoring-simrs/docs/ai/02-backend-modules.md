# 02 — Modul Bisnis & Fitur Backend (`monitoring-simrs`)

## 1. Daftar Modul Independen (`static/server/`)

| Modul | Folder Kode | Folder Migration | Folder Seeder | Tabel Utama |
| :--- | :--- | :--- | :--- | :--- |
| **Template (Core)** | `modules/Template/` | `migrations/Template/` | `seeders/Template/` | `users`, `roles`, `menus`, `permissions` |
| **Dashboard** | `modules/Dashboard/` | *(tanpa tabel khusus)* | — | KPI & ringkasan operasional |
| **Client** | `modules/Client/` | `migrations/Client/` | `seeders/Client/` | `organizations`, `installations` (+ `users.organization_id`) |
| **Billing** | `modules/Billing/` | `migrations/Billing/` | `seeders/Billing/` | `packages`, `orders`, `balance_ledgers` |
| **License** | `modules/License/` | `migrations/License/` | `seeders/License/` | `signing_keys`, `activations` |
| **Auth** | `modules/Auth/` | *(memakai `users` di Template)* | *(UserSeeder)* | `Rbac`, `AuthController`, `UserController` |
| **Audit** | `modules/Audit/` | `migrations/Audit/` | — | `audit_logs` |

## 2. Mekanisme Manifest Menu (`modules/<Module>/Menu/module.php`)
Setiap modul memiliki file `Menu/module.php` yang dibaca otomatis oleh `Modules\Template\Services\ModuleRegistry` (`glob(base_path('modules/*/Menu/module.php'))`).
* Modul hanya dianggap aktif jika seluruh tabel pada `required_tables` sudah ada di database (`Schema::hasTable`).
* Setiap `Menu/module.php` mendeklarasikan `key`, `name`, `required_tables`, `component_keys`, `icons`, `categories`, `menus`, dan `permissions`.

## 3. Cara Menambah Menu Baru Lewat Seeder
1. Tambahkan definisi menu, `component_keys`, `icons`, dan `permissions` pada `modules/<Module>/Menu/module.php`.
2. Daftarkan `component_key` pada frontend `src/router/componentRegistry.ts`.
3. Jalankan:
   ```sh
   php artisan db:seed --class="Database\Seeders\Template\MenuSeeder"
   ```
