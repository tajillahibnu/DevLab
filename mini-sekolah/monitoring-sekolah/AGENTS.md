# Monitoring Sekolah — AI Knowledge Index (Daftar Pustaka)

> **Instruksi untuk AI Agent**: File ini adalah **indeks klasifikasi**. Jangan menumpuk detail teknis di sini. Baca dokumen pada folder `docs/ai/` sesuai klasifikasi tugas yang sedang dikerjakan, dan **selalu perbarui dokumen klasifikasi terkait** setiap kali terjadi perubahan arsitektur, modul, atau standar UI.

## Batasan Workspace
- **`monitoring-sekolah`**: `D:\kantor\development\ID-Grow\DevLab\mini-sekolah\monitoring-sekolah` (Control Plane / Vendor Portal Sekolah)
- **`sekolah-client`**: `D:\kantor\development\ID-Grow\DevLab\mini-sekolah\sekolah-client` (Aplikasi Operasional Sekolah)
- **Stack**: Vue 3 + Vite + TypeScript (`src/`) & Laravel 13 + SQLite/MySQL (`static/server/`).

## Klasifikasi Pustaka Pengetahuan

| Klasifikasi | Fokus Pembahasan | Dokumen |
| :--- | :--- | :--- |
| **1. Arsitektur Inti (`Template`)** | Konsep `Template` vs `Independent Modules`, tanpa hard-FK lintas-modul, dan `ModuleRegistry`. | [docs/ai/01-architecture-template.md](docs/ai/01-architecture-template.md) |
| **2. Modul Bisnis & Fitur Backend** | Daftar modul (`Dashboard`, `Client`, `Billing`, `License`, `Auth`, `Audit`), manifest `Menu/module.php`. | [docs/ai/02-backend-modules.md](docs/ai/02-backend-modules.md) |
| **3. Frontend & Sistem Desain UI** | Aturan `AppHeader` (`useHeaderSearch`, `useHeaderCreateActions`), class CSS resmi `src/style.css`, dan `componentRegistry.ts`. | [docs/ai/03-frontend-design-system.md](docs/ai/03-frontend-design-system.md) |
