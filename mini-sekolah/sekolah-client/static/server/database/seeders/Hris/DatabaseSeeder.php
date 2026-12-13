<?php

namespace Database\Seeders\Hris;

use App\Models\User;
use Illuminate\Database\Seeder;
use Modules\Hris\Models\Room;
use Modules\Hris\Models\Shift;
use Modules\Hris\Models\StaffProfile;
use Modules\Hris\Models\TeachingSchedule;
use Modules\Hris\Models\Unit;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $ipa = Unit::updateOrCreate(['code' => 'MIPA'], ['name' => 'Jurusan MIPA', 'unit_type' => 'jurusan', 'queue_prefix' => 'A', 'floor_label' => 'Lantai 1']);
        $ips = Unit::updateOrCreate(['code' => 'IPS'], ['name' => 'Jurusan IPS', 'unit_type' => 'jurusan', 'queue_prefix' => 'B', 'floor_label' => 'Lantai 2']);
        $tu = Unit::updateOrCreate(['code' => 'TU'], ['name' => 'Tata Usaha & PPDB', 'unit_type' => 'tata_usaha', 'queue_prefix' => 'T', 'floor_label' => 'Lantai 1']);

        $r101 = Room::updateOrCreate(['code' => 'R-101'], ['unit_id' => $ipa->id, 'name' => 'Ruang Kelas X-A', 'room_type' => 'kelas', 'floor_label' => 'Lantai 1', 'capacity' => 36, 'map_x' => 15, 'map_y' => 25]);
        $r102 = Room::updateOrCreate(['code' => 'R-102'], ['unit_id' => $ips->id, 'name' => 'Ruang Kelas XI-B', 'room_type' => 'kelas', 'floor_label' => 'Lantai 2', 'capacity' => 36, 'map_x' => 45, 'map_y' => 25]);
        $rLab = Room::updateOrCreate(['code' => 'LAB-KOM'], ['unit_id' => $ipa->id, 'name' => 'Lab Komputer & CBT', 'room_type' => 'lab', 'floor_label' => 'Lantai 2', 'capacity' => 40, 'map_x' => 75, 'map_y' => 30]);
        Room::updateOrCreate(['code' => 'LOKET-TU'], ['unit_id' => $tu->id, 'name' => 'Ruang Pelayanan TU', 'room_type' => 'tu', 'floor_label' => 'Lantai 1', 'capacity' => 20, 'map_x' => 20, 'map_y' => 70]);

        $shiftPagi = Shift::updateOrCreate(['code' => 'PAGI'], ['name' => 'Shift KBM Pagi', 'start_time' => '07:00', 'end_time' => '14:30', 'grace_minutes' => 15]);
        Shift::updateOrCreate(['code' => 'SIANG'], ['name' => 'Shift Ekskul & TU Siang', 'start_time' => '12:30', 'end_time' => '17:00', 'grace_minutes' => 15]);

        $guruUser = User::where('username', 'guru')->first();
        $waliUser = User::where('username', 'walikelas')->first();
        $bkUser = User::where('username', 'bk')->first();

        $guru = StaffProfile::updateOrCreate(
            ['employee_code' => 'NIP-19880101'],
            [
                'user_id' => $guruUser?->id,
                'unit_id' => $ipa->id,
                'nuptk' => '4433766667110012',
                'name' => 'Budi Santoso, S.Pd., M.Pd.',
                'profession' => 'guru',
                'specialization' => 'Matematika Lanjut',
                'employment_type' => 'pns',
                'sertifikasi_number' => 'SERDIK-2020-001',
                'sertifikasi_status' => 'valid',
                'phone' => '081234567801',
                'email' => 'guru@sman1harapan.sch.id',
            ]
        );

        $wali = StaffProfile::updateOrCreate(
            ['employee_code' => 'NIP-19910415'],
            [
                'user_id' => $waliUser?->id,
                'unit_id' => $ipa->id,
                'nuptk' => '5544769670220034',
                'name' => 'Siti Aminah, S.Pd.',
                'profession' => 'wali_kelas',
                'specialization' => 'Bahasa Indonesia',
                'employment_type' => 'pppk',
                'sertifikasi_number' => 'SERDIK-2022-045',
                'sertifikasi_status' => 'valid',
                'phone' => '081234567802',
                'email' => 'walikelas@sman1harapan.sch.id',
            ]
        );

        StaffProfile::updateOrCreate(
            ['employee_code' => 'NIP-19930920'],
            [
                'user_id' => $bkUser?->id,
                'unit_id' => $tu->id,
                'nuptk' => '6655771672130089',
                'name' => 'Rina Kusuma, S.Psi.',
                'profession' => 'bk',
                'specialization' => 'Bimbingan & Konseling',
                'employment_type' => 'tetap',
                'sertifikasi_status' => 'expiring_soon',
                'phone' => '081234567803',
                'email' => 'bk@sman1harapan.sch.id',
            ]
        );

        $todayIso = now()->dayOfWeekIso;
        TeachingSchedule::updateOrCreate(
            ['staff_profile_id' => $guru->id, 'day_of_week' => $todayIso, 'start_time' => '07:30'],
            ['unit_id' => $ipa->id, 'room_id' => $r101->id, 'shift_id' => $shiftPagi->id, 'end_time' => '09:00', 'subject_name' => 'Matematika Lanjut X-A', 'daily_quota' => 36]
        );
        TeachingSchedule::updateOrCreate(
            ['staff_profile_id' => $wali->id, 'day_of_week' => $todayIso, 'start_time' => '09:30'],
            ['unit_id' => $ips->id, 'room_id' => $r102->id, 'shift_id' => $shiftPagi->id, 'end_time' => '11:00', 'subject_name' => 'Bahasa Indonesia XI-B', 'daily_quota' => 36]
        );
        TeachingSchedule::updateOrCreate(
            ['staff_profile_id' => $guru->id, 'day_of_week' => $todayIso, 'start_time' => '11:15'],
            ['unit_id' => $ipa->id, 'room_id' => $rLab->id, 'shift_id' => $shiftPagi->id, 'end_time' => '12:45', 'subject_name' => 'Informatika Terapan', 'daily_quota' => 40]
        );
    }
}
