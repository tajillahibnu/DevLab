# 02 — Modul Bisnis & Fitur Backend (`sekolah-client`)

| Modul | Folder Kode | Folder Migration | Tabel Utama |
| :--- | :--- | :--- | :--- |
| **Template (Core)** | `modules/Template/` | `migrations/Template/` | `users`, `roles`, `menus`, `permissions` |
| **HRIS** | `modules/Hris/` | `migrations/HRIS/` | `units`, `rooms`, `staff_profiles`, `shifts`, `teaching_schedules`, `staff_attendances` |
| **Academic** | `modules/Academic/` | `migrations/Academic/` | `academic_years`, `students`, `classrooms`, `student_enrollments`, `subjects`, `class_sessions`, `student_assessments`, `counseling_notes`, `school_service_catalog`, `student_service_requests`, `academic_audit_logs`, `online_exams`, `exam_questions`, `exam_attempts` |
| **Queue** | `modules/Queue/` | `migrations/Queue/` | `queue_channels`, `queues`, `reservations` |
| **Inventory** | `modules/Inventory/` | `migrations/Inventory/` | `items`, `item_batches`, `stock_movements` |
| **Billing** | `modules/Billing/` | `migrations/Billing/` | `funding_sources`, `invoices`, `invoice_items`, `invoice_payments` |
| **License** | `modules/License/` | `migrations/License/` | `installation_settings`, `local_usage_ledgers`, `sync_outbox` |
| **Auth** | `modules/Auth/` | — | `SchoolRbac`, `AuthController` |
