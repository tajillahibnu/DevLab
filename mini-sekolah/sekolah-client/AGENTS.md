# Sekolah Client — AI Knowledge Index (Daftar Pustaka)

> **Instruksi untuk AI Agent**: File ini adalah **indeks klasifikasi**. Baca dokumen di `docs/ai/` sebelum memodifikasi arsitektur atau modul.

## Batasan Workspace
- **`sekolah-client`**: `D:\kantor\development\ID-Grow\DevLab\mini-sekolah\sekolah-client` (Aplikasi Operasional Sekolah)
- **`monitoring-sekolah`**: `D:\kantor\development\ID-Grow\DevLab\mini-sekolah\monitoring-sekolah` (Control Plane / Vendor Portal)
- **Stack**: Vue 3 + Vite + TypeScript (`src/`, `plugins/*`) & Laravel 13 + SQLite/MySQL (`static/server/`).

## Klasifikasi Pustaka Pengetahuan

| Klasifikasi | Fokus Pembahasan | Dokumen |
| :--- | :--- | :--- |
| **1. Arsitektur Inti (`Template`)** | Konsep `Template` vs `Independent Modules`, aturan tanpa hard-FK lintas-modul, dan `ModuleRegistry`. | [docs/ai/01-architecture-template.md](docs/ai/01-architecture-template.md) |
| **2. Modul Bisnis & Fitur Backend** | Daftar modul independen (`Hris`, `Academic`, `Queue`, `Inventory`, `Billing`, `License`, `Auth`), manifest `Menu/module.php`. | [docs/ai/02-backend-modules.md](docs/ai/02-backend-modules.md) |
| **3. Frontend & Sistem Desain UI** | Aturan `AppHeader` (`useHeaderSearch`, `useHeaderCreateActions`, `useHeaderWidgets`), class CSS resmi `src/style.css`, dan `componentRegistry.ts`. | [docs/ai/03-frontend-design-system.md](docs/ai/03-frontend-design-system.md) |
