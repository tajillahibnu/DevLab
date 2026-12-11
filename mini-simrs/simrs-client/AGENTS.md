# SIMRS Client — AI Knowledge Index (Daftar Pustaka)

> **Instruksi untuk AI Agent**: File ini adalah **indeks klasifikasi**. Jangan menumpuk detail teknis di sini. Baca dokumen pada folder `docs/ai/` sesuai klasifikasi tugas yang sedang dikerjakan, dan **selalu perbarui dokumen klasifikasi terkait** (serta indeks ini jika ada file baru) setiap kali terjadi perubahan arsitektur, modul, atau standar UI.

## Batasan Workspace
- **`simrs-client`**: `D:\kantor\development\ID-Grow\DevLab\mini-simrs\simrs-client` (Aplikasi Operasional RS/Klinik)
- **`monitoring-simrs`**: `D:\kantor\development\ID-Grow\DevLab\mini-simrs\monitoring-simrs` (Control Plane / Vendor Portal)
- **Stack**: Vue 3 + Vite + TypeScript (`src/`) & Laravel + SQLite/MySQL (`static/server/`).

## Klasifikasi Pustaka Pengetahuan

| Klasifikasi | Fokus Pembahasan | Dokumen |
| :--- | :--- | :--- |
| **0. Struktur Direktori** | Peta folder lengkap frontend (`src/`), backend (`static/server/modules/`), migration, dan seeder. | [docs/ai/00-directory-structure.md](docs/ai/00-directory-structure.md) |
| **1. Arsitektur Inti (`Template`)** | Konsep `Template` vs `Independent Modules`, struktur migration & seeder `Template`, aturan tanpa hard-FK lintas-modul, dan `ModuleRegistry`. | [docs/ai/01-architecture-template.md](docs/ai/01-architecture-template.md) |
| **2. Modul Bisnis & Fitur Backend** | Daftar modul independen (`Hris`, `His`, `Queue`, `Inventory`, `Pharmacy`, `Billing`, `License`, `Auth`), manifest `Menu/module.php`, dan panduan menambah menu/modul baru. | [docs/ai/02-backend-modules.md](docs/ai/02-backend-modules.md) |
| **3. Frontend & Sistem Desain UI** | Aturan `AppHeader` (`useHeaderSearch`, `useHeaderCreateActions`), class CSS resmi `src/style.css`, pola tree menu, dan `componentRegistry.ts`. | [docs/ai/03-frontend-design-system.md](docs/ai/03-frontend-design-system.md) |
| **4. Verifikasi & Alur Kerja** | Perintah verifikasi backend (`migrate:fresh --seed`, `php artisan test`), frontend (`npm run build`), dan checklist konsistensi antar sesi. | [docs/ai/04-testing-and-workflow.md](docs/ai/04-testing-and-workflow.md) |
