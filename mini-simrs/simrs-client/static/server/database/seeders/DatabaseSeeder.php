<?php

namespace Database\Seeders;

use Modules\Hris\Models\DoctorSchedule;
use Modules\License\Models\InstallationSetting;
use Modules\Billing\Models\Insurer;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemBatch;
use Modules\His\Models\Patient;
use Modules\Queue\Models\QueueChannel;
use Modules\Hris\Models\Room;
use Modules\His\Models\ServiceCatalog;
use Modules\Hris\Models\Shift;
use Modules\Hris\Models\StaffProfile;
use Modules\Hris\Models\Unit;
use App\Models\User;
use Modules\Auth\Support\HospitalRbac;
use Modules\Management\Models\Role;
use Modules\Management\Services\RbacSyncService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $setting = InstallationSetting::firstOrCreate(
            ['id' => 1],
            [
                'facility_name' => 'RS Harapan Sehat',
                'facility_address' => 'Jl. Kesehatan No. 12, Jakarta',
                'facility_phone' => '021-5550123',
                'facility_timezone' => 'WIB',
                'receipt_footer' => 'Semoga lekas sembuh · Simpan bukti ini sebagai arsip resmi',
                'require_initial_assessment_before_soap' => false,
                'installation_uid' => 'INST-RS-DEMO-LAN',
                'connectivity_mode' => 'offline',
                'monitoring_base_url' => 'http://127.0.0.1:8001',
                'license_status' => 'unactivated',
                'last_monotonic_ts' => now()->timestamp,
            ]
        );

        if (blank($setting->facility_address)) {
            $setting->update([
                'facility_address' => 'Jl. Kesehatan No. 12, Jakarta',
                'facility_phone' => '021-5550123',
                'facility_timezone' => 'WIB',
                'receipt_footer' => 'Semoga lekas sembuh · Simpan bukti ini sebagai arsip resmi',
            ]);
        }

        $superAdminUser = User::updateOrCreate(
            ['email' => 'superadmin@rsharapansehat.id'],
            [
                'name' => 'Super Admin SIMRS',
                'username' => 'superadmin',
                'password' => Hash::make('password'),
                'role' => HospitalRbac::ROLE_SUPER_ADMIN,
                'is_active' => true,
            ]
        );

        $adminRsUser = User::updateOrCreate(
            ['email' => 'admin.rs@rsharapansehat.id'],
            [
                'name' => 'Admin IT RS',
                'username' => 'admin.rs',
                'password' => Hash::make('password'),
                'role' => HospitalRbac::ROLE_ADMIN_RS,
                'is_active' => true,
            ]
        );

        $dokterUser = User::updateOrCreate(
            ['email' => 'dokter@rsharapansehat.id'],
            [
                'name' => 'dr. Anisa Pratama',
                'username' => 'dokter',
                'password' => Hash::make('password'),
                'role' => HospitalRbac::ROLE_DOKTER,
                'is_active' => true,
            ]
        );

        $perawatUser = User::updateOrCreate(
            ['email' => 'perawat@rsharapansehat.id'],
            [
                'name' => 'Ns. Rina Kartika',
                'username' => 'perawat',
                'password' => Hash::make('password'),
                'role' => HospitalRbac::ROLE_PERAWAT,
                'is_active' => true,
            ]
        );

        $farmasiUser = User::updateOrCreate(
            ['email' => 'farmasi@rsharapansehat.id'],
            [
                'name' => 'Apt. Budi Santoso',
                'username' => 'farmasi',
                'password' => Hash::make('password'),
                'role' => HospitalRbac::ROLE_FARMASI,
                'is_active' => true,
            ]
        );

        $kasirUser = User::updateOrCreate(
            ['email' => 'kasir@rsharapansehat.id'],
            [
                'name' => 'Kasir Utama',
                'username' => 'kasir',
                'password' => Hash::make('password'),
                'role' => HospitalRbac::ROLE_KASIR,
                'is_active' => true,
            ]
        );

        $rbac = app(RbacSyncService::class);
        $rbac->ensureDefaultsSeeded();
        foreach ([$superAdminUser, $adminRsUser, $dokterUser, $perawatUser, $farmasiUser, $kasirUser] as $u) {
            $rbac->syncUserDefaultRole($u);
        }

        // Contoh multi-role: Superadmin dapat simulasi Admin RS & Dokter; Admin RS juga pegang HRD
        $roleIdsBySlug = Role::pluck('id', 'slug');
        if (isset($roleIdsBySlug['superadmin'], $roleIdsBySlug['admin_rs'], $roleIdsBySlug['dokter'])) {
            $superAdminUser->roles()->syncWithoutDetaching([
                $roleIdsBySlug['admin_rs'] => ['is_primary' => false],
                $roleIdsBySlug['dokter'] => ['is_primary' => false],
            ]);
        }
        if (isset($roleIdsBySlug['admin_rs'], $roleIdsBySlug['hrd'])) {
            $adminRsUser->roles()->syncWithoutDetaching([
                $roleIdsBySlug['hrd'] => ['is_primary' => false],
            ]);
        }

        $admisi = Unit::firstOrCreate(
            ['code' => 'ADMISI'],
            ['name' => 'Loket Pendaftaran / Umum', 'unit_type' => 'poli', 'queue_prefix' => 'U', 'floor_label' => 'Lantai 1 · Lobi Utama']
        );
        $poliUmum = Unit::firstOrCreate(
            ['code' => 'POLI-UMUM'],
            ['name' => 'Poli Umum', 'unit_type' => 'poli', 'queue_prefix' => 'A', 'floor_label' => 'Lantai 1 · Sayap Kiri']
        );
        $poliGigi = Unit::firstOrCreate(
            ['code' => 'POLI-GIGI'],
            ['name' => 'Poli Gigi', 'unit_type' => 'poli', 'queue_prefix' => 'B', 'floor_label' => 'Lantai 1 · Sayap Kanan']
        );
        $farmasi = Unit::firstOrCreate(
            ['code' => 'FARMASI'],
            ['name' => 'Instalasi Farmasi', 'unit_type' => 'farmasi', 'queue_prefix' => 'F', 'floor_label' => 'Lantai 1 · Lobi Depan']
        );
        $lab = Unit::firstOrCreate(
            ['code' => 'LAB'],
            ['name' => 'Laboratorium', 'unit_type' => 'poli', 'queue_prefix' => 'L', 'floor_label' => 'Lantai 1 · Belakang']
        );
        $radiologi = Unit::firstOrCreate(
            ['code' => 'RADIOLOGI'],
            ['name' => 'Radiologi', 'unit_type' => 'poli', 'queue_prefix' => 'R', 'floor_label' => 'Lantai 1 · Belakang']
        );

        $room1 = Room::firstOrCreate(
            ['code' => 'R-POLI-01'],
            ['name' => 'Ruang Praktik 01', 'floor_label' => 'Lantai 1 · Sayap Kiri', 'room_type' => 'consultation']
        );
        $room2 = Room::firstOrCreate(
            ['code' => 'R-POLI-02'],
            ['name' => 'Ruang Praktik 02', 'floor_label' => 'Lantai 1 · Sayap Kanan', 'room_type' => 'consultation']
        );

        QueueChannel::firstOrCreate(
            ['code' => 'UMUM-ADMISI'],
            [
                'name' => 'Antrian Umum / Loket Pendaftaran',
                'category' => 'general',
                'prefix' => 'U',
                'unit_id' => $admisi->id,
                'requires_identity' => false,
                'requires_doctor_schedule' => false,
            ]
        );
        QueueChannel::firstOrCreate(
            ['code' => 'KONSUL-POLI'],
            [
                'name' => 'Antrian Konsultasi Dokter',
                'category' => 'consultation',
                'prefix' => 'A',
                'unit_id' => $poliUmum->id,
                'requires_identity' => true,
                'requires_doctor_schedule' => true,
            ]
        );
        QueueChannel::firstOrCreate(
            ['code' => 'FARMASI-OBAT'],
            [
                'name' => 'Antrian Penyerahan Obat Farmasi',
                'category' => 'supporting',
                'prefix' => 'F',
                'unit_id' => $farmasi->id,
                'requires_identity' => true,
                'requires_doctor_schedule' => false,
            ]
        );
        QueueChannel::firstOrCreate(
            ['code' => 'LAB-SAMPLING'],
            [
                'name' => 'Antrian Laboratorium',
                'category' => 'supporting',
                'prefix' => 'L',
                'unit_id' => $lab->id,
                'requires_identity' => true,
                'requires_doctor_schedule' => false,
            ]
        );
        QueueChannel::firstOrCreate(
            ['code' => 'RAD-PERIKSA'],
            [
                'name' => 'Antrian Radiologi',
                'category' => 'supporting',
                'prefix' => 'R',
                'unit_id' => $radiologi->id,
                'requires_identity' => true,
                'requires_doctor_schedule' => false,
            ]
        );

        $shiftPagi = Shift::firstOrCreate(
            ['code' => 'PAGI'],
            ['name' => 'Shift Pagi', 'start_time' => '07:00', 'end_time' => '14:00']
        );
        $shiftSiang = Shift::firstOrCreate(
            ['code' => 'SIANG'],
            ['name' => 'Shift Siang', 'start_time' => '14:00', 'end_time' => '21:00']
        );
        Shift::firstOrCreate(
            ['code' => 'MALAM'],
            ['name' => 'Shift Malam', 'start_time' => '21:00', 'end_time' => '07:00']
        );

        $dr1 = StaffProfile::updateOrCreate(
            ['employee_code' => 'DR-001'],
            [
                'user_id' => $dokterUser->id,
                'unit_id' => $poliUmum->id,
                'name' => 'dr. Anisa Pratama',
                'profession' => 'dokter',
                'specialization' => 'Umum',
                'str_number' => 'STR-31-2024-001',
                'str_expires_at' => now()->addYears(3)->toDateString(),
                'sip_number' => 'SIP-2026-001',
                'sip_expires_at' => now()->addYears(2)->toDateString(),
                'email' => 'dokter@rsharapansehat.id',
                'employment_type' => 'tetap',
            ]
        );

        $dr2 = StaffProfile::updateOrCreate(
            ['employee_code' => 'DR-002'],
            [
                'unit_id' => $poliUmum->id,
                'name' => 'dr. Hendra Kusuma',
                'profession' => 'dokter',
                'specialization' => 'Umum',
                'str_number' => 'STR-31-2023-088',
                'str_expires_at' => now()->addDays(40)->toDateString(),
                'sip_number' => 'SIP-2026-002',
                'sip_expires_at' => now()->addYear()->toDateString(),
                'employment_type' => 'kontrak',
            ]
        );

        // 2 doctors sharing R-POLI-01 at different hours!
        foreach ([1, 2, 3, 4, 5, 6, 7] as $day) {
            DoctorSchedule::updateOrCreate(
                [
                    'staff_id' => $dr1->id,
                    'unit_id' => $poliUmum->id,
                    'day_of_week' => $day,
                    'start_time' => '08:00',
                ],
                [
                    'room_id' => $room1->id,
                    'shift_id' => $shiftPagi->id,
                    'end_time' => '13:00',
                    'reservation_quota' => 10,
                    'walkin_quota' => 20,
                    'quota_per_session' => 30,
                    'reservation_grace_minutes' => 30,
                    'is_active' => true,
                ]
            );

            DoctorSchedule::updateOrCreate(
                [
                    'staff_id' => $dr2->id,
                    'unit_id' => $poliUmum->id,
                    'day_of_week' => $day,
                    'start_time' => '14:00',
                ],
                [
                    'room_id' => $room1->id,
                    'shift_id' => $shiftSiang->id,
                    'end_time' => '20:00',
                    'reservation_quota' => 8,
                    'walkin_quota' => 15,
                    'quota_per_session' => 23,
                    'reservation_grace_minutes' => 30,
                    'is_active' => true,
                ]
            );
        }

        // Keep $poliGigi & $room2 referenced cleanly
        unset($poliGigi, $room2);

        Patient::updateOrCreate(
            ['mrn' => 'RM-000001'],
            [
                'nik' => '3174011405900001',
                'bpjs_number' => '0001234567890',
                'name' => 'Siti Aminah',
                'gender' => 'P',
                'birth_date' => '1990-05-14',
                'phone' => '081234567890',
                'address' => 'Jl. Melati No. 8',
            ]
        );

        $pct = Item::updateOrCreate(
            ['sku' => 'OBT-PCT-500'],
            [
                'name' => 'Paracetamol 500mg',
                'category' => 'medicine',
                'drug_class' => 'bebas',
                'dosage_form' => 'tablet',
                'strength' => '500 mg',
                'requires_prescription' => false,
                'unit_label' => 'tablet',
                'stock_qty' => 250,
                'min_stock' => 30,
                'sell_price_idr' => 1500,
            ]
        );

        $amx = Item::updateOrCreate(
            ['sku' => 'OBT-AMX-500'],
            [
                'name' => 'Amoxicillin 500mg',
                'category' => 'medicine',
                'drug_class' => 'keras',
                'dosage_form' => 'kapsul',
                'strength' => '500 mg',
                'requires_prescription' => true,
                'unit_label' => 'kapsul',
                'stock_qty' => 120,
                'min_stock' => 20,
                'sell_price_idr' => 3500,
            ]
        );

        ItemBatch::firstOrCreate(
            ['item_id' => $pct->id, 'batch_no' => 'BATCH-PCT-26A'],
            [
                'expired_at' => now()->addMonths(10)->toDateString(),
                'qty_received' => 250,
                'qty_remaining' => 250,
                'buy_price_idr' => 800,
            ]
        );

        ItemBatch::firstOrCreate(
            ['item_id' => $amx->id, 'batch_no' => 'BATCH-AMX-26A'],
            [
                'expired_at' => now()->addMonths(8)->toDateString(),
                'qty_received' => 120,
                'qty_remaining' => 120,
                'buy_price_idr' => 2100,
            ]
        );

        $chLab = QueueChannel::where('code', 'LAB-SAMPLING')->first();
        $chRad = QueueChannel::where('code', 'RAD-PERIKSA')->first();

        ServiceCatalog::firstOrCreate(
            ['code' => 'KONSUL-UMUM'],
            [
                'name' => 'Konsultasi Dokter Umum',
                'category' => 'consultation',
                'unit_id' => $poliUmum->id,
                'facility_fee_idr' => 25000,
                'doctor_fee_idr' => 75000,
                'total_price_idr' => 100000,
            ]
        );

        ServiceCatalog::firstOrCreate(
            ['code' => 'TIND-NEBU'],
            [
                'name' => 'Tindakan Nebulizer',
                'category' => 'procedure',
                'unit_id' => $poliUmum->id,
                'facility_fee_idr' => 45000,
                'doctor_fee_idr' => 35000,
                'total_price_idr' => 80000,
            ]
        );

        ServiceCatalog::firstOrCreate(
            ['code' => 'LAB-DL'],
            [
                'name' => 'Pemeriksaan Darah Lengkap',
                'category' => 'laboratory',
                'unit_id' => $lab->id,
                'queue_channel_id' => $chLab?->id,
                'facility_fee_idr' => 95000,
                'doctor_fee_idr' => 25000,
                'total_price_idr' => 120000,
            ]
        );

        ServiceCatalog::firstOrCreate(
            ['code' => 'RAD-THX'],
            [
                'name' => 'Foto Rontgen Thorax PA',
                'category' => 'radiology',
                'unit_id' => $radiologi->id,
                'queue_channel_id' => $chRad?->id,
                'facility_fee_idr' => 140000,
                'doctor_fee_idr' => 60000,
                'total_price_idr' => 200000,
            ]
        );

        Insurer::firstOrCreate(
            ['code' => 'ASUR-CASHLESS'],
            [
                'name' => 'Asuransi Kesehatan Swasta (Cashless 80%)',
                'insurer_type' => 'private_insurance',
                'default_claim_type' => 'direct_deduct',
                'coverage_mode' => 'percentage',
                'coverage_value' => 80,
            ]
        );

        Insurer::firstOrCreate(
            ['code' => 'CORP-REIMB'],
            [
                'name' => 'Jaminan Perusahaan Mitra (Reimburse)',
                'insurer_type' => 'corporate',
                'default_claim_type' => 'reimburse',
                'coverage_mode' => 'full',
                'coverage_value' => 100,
            ]
        );
    }
}
