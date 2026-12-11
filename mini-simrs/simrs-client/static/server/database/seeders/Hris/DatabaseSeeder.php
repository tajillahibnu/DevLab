<?php

namespace Database\Seeders\Hris;

use App\Models\User;
use Illuminate\Database\Seeder;
use Modules\Hris\Models\DoctorSchedule;
use Modules\Hris\Models\Room;
use Modules\Hris\Models\Shift;
use Modules\Hris\Models\StaffProfile;
use Modules\Hris\Models\Unit;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Unit::firstOrCreate(
            ['code' => 'ADMISI'],
            ['name' => 'Loket Pendaftaran / Umum', 'unit_type' => 'poli', 'queue_prefix' => 'U', 'floor_label' => 'Lantai 1 · Lobi Utama']
        );
        $poliUmum = Unit::firstOrCreate(
            ['code' => 'POLI-UMUM'],
            ['name' => 'Poli Umum', 'unit_type' => 'poli', 'queue_prefix' => 'A', 'floor_label' => 'Lantai 1 · Sayap Kiri']
        );
        Unit::firstOrCreate(
            ['code' => 'POLI-GIGI'],
            ['name' => 'Poli Gigi', 'unit_type' => 'poli', 'queue_prefix' => 'B', 'floor_label' => 'Lantai 1 · Sayap Kanan']
        );
        Unit::firstOrCreate(
            ['code' => 'FARMASI'],
            ['name' => 'Instalasi Farmasi', 'unit_type' => 'farmasi', 'queue_prefix' => 'F', 'floor_label' => 'Lantai 1 · Lobi Depan']
        );
        Unit::firstOrCreate(
            ['code' => 'LAB'],
            ['name' => 'Laboratorium', 'unit_type' => 'poli', 'queue_prefix' => 'L', 'floor_label' => 'Lantai 1 · Belakang']
        );
        Unit::firstOrCreate(
            ['code' => 'RADIOLOGI'],
            ['name' => 'Radiologi', 'unit_type' => 'poli', 'queue_prefix' => 'R', 'floor_label' => 'Lantai 1 · Belakang']
        );

        $room1 = Room::firstOrCreate(
            ['code' => 'R-POLI-01'],
            ['name' => 'Ruang Praktik 01', 'floor_label' => 'Lantai 1 · Sayap Kiri', 'room_type' => 'consultation']
        );
        Room::firstOrCreate(
            ['code' => 'R-POLI-02'],
            ['name' => 'Ruang Praktik 02', 'floor_label' => 'Lantai 1 · Sayap Kanan', 'room_type' => 'consultation']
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

        $dokterUser = User::where('email', 'dokter@rsharapansehat.id')->first();

        $dr1 = StaffProfile::updateOrCreate(
            ['employee_code' => 'DR-001'],
            [
                'user_id' => $dokterUser?->id,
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
    }
}
