# 01 — Arsitektur Inti (`Template`) & Independensi Modul

## 1. Prinsip Utama: `Template` + `Independent Modules`
Aplikasi dibangun dengan pola **Modular Monolith (Product-Line Architecture)** agar modul bisnis (seperti `HRIS`, `HIS`, `Inventory`) dapat dijual atau dipasang terpisah pada base produk lain selain rumah sakit tanpa saling bergantung.

* **`Template` (Inti Aplikasi — Wajib Ada)**:
  Mengatur fondasi aplikasi yang selalu ada di setiap produk: autentikasi, user, RBAC (role & permission), menu dinamis, dan *module discovery*.
  * **Penamaan**: Selalu gunakan nama **`Template`** (bukan `System` dan bukan `Management` agar tidak ambigu dengan manajemen pegawai).
* **`Independent Modules` (Modul Bisnis Pluggable)**:
  Berdiri sendiri secara skema database, seeder, manifest menu, dan controller.

## 2. Struktur `Template` di Backend (`static/server/`)
* **Modul Kode**: `modules/Template/`
  * `Controllers/`: `MenuController.php`, `RoleController.php`
  * `Models/`: `Menu.php`, `Role.php`, `Permission.php`
  * `Services/`: `ModuleRegistry.php`, `RbacSyncService.php`
  * `Menu/module.php`: Manifest menu & permission inti `Template` (`/manajemen-akses`, `rbac.manage`).
* **Migrations**: `database/migrations/Template/`
  * `0001_01_01_000000_create_users_table.php`
  * `0001_01_01_000001_create_cache_table.php`
  * `0001_01_01_000002_create_jobs_table.php`
  * `0001_01_01_000003_create_template_rbac_and_menus_tables.php` (termasuk kolom `username`, `role`, `active_role_id`, `is_active` pada `users`, serta `module_key` dan `is_system` pada `menus` & `permissions`).
* **Seeders**: `database/seeders/Template/`
  * `DatabaseSeeder.php` (memanggil `RoleSeeder`, `MenuSeeder`, `UserSeeder`)
  * `RoleSeeder.php` (memanggil `RbacSyncService::syncRoles()`)
  * `MenuSeeder.php` (memanggil `RbacSyncService::syncMenusAndPermissions()` dari `ModuleRegistry`)
  * `UserSeeder.php`

## 3. Aturan Ketat Independensi
1. **Dilarang Hardcode Modul Bisnis di `Template`**: `RbacSyncService` dan `Template\MenuSeeder` tidak boleh menyimpan array statis menu/component_key milik `HIS`, `HRIS`, dll.
2. **Dilarang Hard Foreign Key Lintas-Modul**: Referensi ke tabel modul lain wajib memakai `unsignedBigInteger(...)->index()` tanpa `->constrained('tabel_modul_lain')`, agar modul tetap bisa dimigrasi walau modul pasangannya tidak di-install.
3. **Dilarang Hard Import Lintas-Modul di `Template`**: Contoh di `MenuController` dan `RoleController`, pemanggilan `ClinicalAuditService` dilakukan secara opsional menggunakan `class_exists(...)`.
4. **Auto-Load Migration**: `AppServiceProvider::boot()` otomatis memuat semua subdirektori di `database/migrations/*`.
