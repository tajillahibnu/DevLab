# 00 — Struktur Direktori & Pengelompokan File (`monitoring-simrs`)

```text
/
├── docs/ai/                        # Pustaka pengetahuan AI terklasifikasi
├── src/                            # Area Frontend (Vue 3 + Vite + TypeScript)
│   ├── components/                 # Komponen UI Global (HisButton, AppModal, AppHeader, dll)
│   ├── features/                   # Modul Berbasis Fitur (Feature-Driven)
│   │   ├── activations/            # Aktivasi, Saldo & Signing Keys
│   │   ├── audit-logs/             # Audit Log Sistem
│   │   ├── auth/                   # Login & Session
│   │   ├── clients/                # Klinik, RS & Instalasi
│   │   ├── management/             # UI Manajemen Menu, Role & Multi-Role
│   │   ├── orders/                 # Paket & Verifikasi Order
│   │   ├── overview/               # Ringkasan Operasional
│   │   └── users/                  # Pengguna & RBAC
│   ├── lib/                        # Helper global (api, headerSearch, headerActions, menuIcons)
│   ├── router/                     # Vue Router & componentRegistry.ts
│   └── style.css                   # Desain sistem & class CSS resmi
├── static/server/                  # Area Backend (Laravel Modular)
│   ├── app/                        # Laravel Core (User model, Middleware, AppServiceProvider)
│   ├── modules/                    # Arsitektur Modular Independen
│   │   ├── Template/               # Inti Aplikasi (RBAC, Menu, ModuleRegistry, Menu/module.php)
│   │   ├── Dashboard/              # Modul Ringkasan (Controllers, Menu/module.php)
│   │   ├── Client/                 # Modul Organisasi & Instalasi (Menu/module.php)
│   │   ├── Billing/                # Modul Paket, Order & Ledger (Menu/module.php)
│   │   ├── License/                # Modul Aktivasi & Signing Keys (Menu/module.php)
│   │   ├── Auth/                   # Autentikasi & Rbac (Menu/module.php)
│   │   └── Audit/                  # Modul Audit Log (Menu/module.php)
│   ├── database/
│   │   ├── migrations/
│   │   │   ├── Template/           # Tabel inti (users, cache, jobs, roles, menus, permissions)
│   │   │   └── <Module>/           # Migration per modul tanpa hard-FK lintas-modul
│   │   └── seeders/
│   │       ├── DatabaseSeeder.php  # Memanggil Template lalu modul yang tabelnya aktif
│   │       ├── Template/           # RoleSeeder, MenuSeeder, UserSeeder
│   │       └── <Module>/           # Seeder data per modul
│   ├── routes/                     # Core Laravel Routes
│   └── tests/                      # PHPUnit Feature & Unit Tests
├── scripts/                        # Dev/Build Runner Scripts
├── AGENTS.md                       # Daftar Pustaka / Indeks Klasifikasi AI
├── vite.config.js                  # Konfigurasi Vite & Proxy
└── package.json                    # Node Dependencies
```
