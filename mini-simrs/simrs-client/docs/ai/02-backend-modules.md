# 02 — Modul Bisnis & Fitur Backend (`simrs-client`)

## 1. Daftar Modul Independen (`static/server/`)

| Modul | Folder Kode | Folder Migration | Folder Seeder | Tabel Utama |
| :--- | :--- | :--- | :--- | :--- |
| **Template (Core)** | `modules/Template/` | `migrations/Template/` | `seeders/Template/` | `users`, `roles`, `menus`, `permissions` |
| **HRIS** | `modules/Hris/` | `migrations/HRIS/` | `seeders/Hris/` | `units`, `rooms`, `staff_profiles`, `shifts`, `doctor_schedules`, `staff_attendances` |
| **HIS (Klinis)** | `modules/His/` | `migrations/HIS/` | `seeders/His/` | `patients`, `encounters`, `initial_assessments`, `soap_notes`, `service_catalog`, `encounter_services`, `clinical_audit_logs` |
| **Queue (Antrian)** | `modules/Queue/` | `migrations/Queue/` | `seeders/Queue/` | `queue_channels`, `queues`, `reservations` |
| **Inventory** | `modules/Inventory/` | `migrations/Inventory/` | `seeders/Inventory/` | `items`, `item_batches`, `stock_movements` |
| **Pharmacy** | `modules/Pharmacy/` | `migrations/Pharmacy/` | `seeders/Pharmacy/` | `prescriptions`, `prescription_items`, `prescription_compound_ingredients` |
| **Billing** | `modules/Billing/` | `migrations/Billing/` | `seeders/Billing/` | `insurers`, `invoices`, `invoice_items`, `invoice_payments` |
| **License** | `modules/License/` | `migrations/License/` | `seeders/License/` | `installation_settings`, `local_usage_ledgers`, `sync_outbox` |
| **Auth** | `modules/Auth/` | *(memakai `users` di Template)* | *(UserSeeder)* | `HospitalRbac`, `AuthController` |

## 2. Mekanisme Manifest Menu (`modules/<Module>/Menu/module.php`)
Setiap modul memiliki file `Menu/module.php` yang dibaca otomatis oleh `Modules\Template\Services\ModuleRegistry` (`glob(base_path('modules/*/Menu/module.php'))`).
* Modul hanya dianggap aktif jika seluruh tabel pada `required_tables` sudah ada di database (`Schema::hasTable`).
* Setiap `Menu/module.php` mendeklarasikan:
  * `key`, `name`, `is_system` (opsional)
  * `required_tables`: daftar tabel penentu modul aktif
  * `component_keys` & `icons`: whitelist untuk validasi `MenuController`
  * `categories`: header kategori sidebar
  * `menus`: daftar item menu (`label`, `to`, `category`, `order_num`, `component_key`, `roles`)
  * `permissions`: daftar permission (`slug`, `component_key`, `description`)

## 3. Cara Menambah Menu Baru Lewat Seeder
1. Tambahkan definisi menu, `component_keys`, `icons`, dan `permissions` pada `modules/<Module>/Menu/module.php` (atau buat modul baru).
2. Daftarkan `component_key` pada frontend `src/router/componentRegistry.ts`.
3. Jalankan:
   ```sh
   php artisan db:seed --class="Database\Seeders\Template\MenuSeeder"
   ```
4. Pada root `database/seeders/DatabaseSeeder.php`, seeder modul dipanggil kondisional via `Schema::hasTable(...)`.
