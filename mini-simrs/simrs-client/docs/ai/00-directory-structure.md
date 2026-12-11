# 00 — Struktur Direktori & Pengelompokan File (`simrs-client`)

```text
/
├── docs/ai/                        # Pustaka pengetahuan AI terklasifikasi
├── src/                            # Area Frontend (Vue 3 + Vite + TypeScript)
│   ├── components/                 # Komponen UI Global (HisButton, AppModal, AppHeader, dll)
│   ├── features/                   # Modul Berbasis Fitur (Feature-Driven)
│   │   ├── antrian/                # Antrian & Reservasi
│   │   ├── auth/                   # Login & Session
│   │   ├── billing/                # Billing & Asuransi
│   │   ├── farmasi/                # Farmasi & Telaah
│   │   ├── hris/                   # HRIS & Penjadwalan
│   │   ├── inventaris/             # Inventaris & Batch
│   │   ├── layanan/                # Master Layanan
│   │   ├── lisensi/                # Aktivasi & Print Gate
│   │   ├── management/             # UI Manajemen Menu, Role & Multi-Role
│   │   └── rawat-jalan/            # Rawat Jalan & SOAP
│   ├── lib/                        # Helper global (api, headerSearch, headerActions, menuIcons)
│   ├── router/                     # Vue Router & componentRegistry.ts
│   ├── styles/                     # Theme tokens
│   └── style.css                   # Desain sistem & class CSS resmi (.card, .tbl, .tab-bar, dll)
├── static/server/                  # Area Backend (Laravel Modular)
│   ├── app/                        # Laravel Core (User model, Middleware, AppServiceProvider)
│   ├── modules/                    # Arsitektur Modular Independen
│   │   ├── Template/               # Inti Aplikasi (RBAC, Menu, ModuleRegistry, Menu/module.php)
│   │   ├── Hris/                   # Modul Kepegawaian (Controllers, Models, Menu/module.php)
│   │   ├── His/                    # Modul Klinis (Controllers, Models, Services, Menu/module.php)
│   │   ├── Queue/                  # Modul Antrian (Controllers, Models, Menu/module.php)
│   │   ├── Inventory/              # Modul Inventaris (Controllers, Models, Menu/module.php)
│   │   ├── Pharmacy/               # Modul Farmasi (Controllers, Models, Menu/module.php)
│   │   ├── Billing/                # Modul Billing (Controllers, Models, Menu/module.php)
│   │   ├── License/                # Modul Lisensi & Print Gate (Menu/module.php)
│   │   └── Auth/                   # Autentikasi & HospitalRbac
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
