# 02 — Modul Bisnis & Fitur Backend (`monitoring-sekolah`)

| Modul | Folder Kode | Folder Migration | Tabel Utama |
| :--- | :--- | :--- | :--- |
| **Template (Core)** | `modules/Template/` | `migrations/Template/` | `users`, `roles`, `menus`, `permissions` |
| **Dashboard** | `modules/Dashboard/` | — | Ringkasan KPI sekolah & aktivasi |
| **Client** | `modules/Client/` | `migrations/Client/` | `organizations` (NPSN, jenjang SD/SMP/SMA/SMK/Yayasan), `installations` |
| **Billing** | `modules/Billing/` | `migrations/Billing/` | `packages`, `orders`, `balance_ledgers` (`external_usage_ref`) |
| **License** | `modules/License/` | `migrations/License/` | `signing_keys`, `activations` (ECDSA ES256 `SEKOLAH-LIC`) |
| **Auth** | `modules/Auth/` | — | `Rbac`, `AuthController`, `UserController` |
| **Audit** | `modules/Audit/` | `migrations/Audit/` | `audit_logs` |
