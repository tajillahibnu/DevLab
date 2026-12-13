# 01 — Arsitektur Inti (`Template`) & Independensi Modul (`sekolah-client`)

- `Template` (`modules/Template/`) mengelola RBAC, role, menu dinamis, permission, dan `ModuleRegistry`.
- Dilarang hardcode menu bisnis di `Template` dan dilarang memakai hard-FK lintas-modul (`unsignedBigInteger(...)->index()` saja).
- `AppServiceProvider::boot()` otomatis memuat semua subdirektori `database/migrations/*`.
