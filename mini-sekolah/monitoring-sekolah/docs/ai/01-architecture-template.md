# 01 — Arsitektur Inti (`Template`) & Independensi Modul (`monitoring-sekolah`)

- `Template` (`modules/Template/`) menangani RBAC, Role, Menu Dinamis, Permission, dan `ModuleRegistry`.
- `AppServiceProvider::boot()` memuat seluruh subdirektori di `database/migrations/*` otomatis.
- Dilarang hardcode menu modul bisnis di `Template` dan dilarang memakai hard-FK lintas-modul.
