<?php

namespace Database\Seeders\Academic;

use Illuminate\Database\Seeder;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Classroom;
use Modules\Academic\Models\SchoolServiceCatalog;
use Modules\Academic\Models\Student;
use Modules\Academic\Models\StudentEnrollment;
use Modules\Academic\Models\Subject;
use Modules\Billing\Models\FundingSource;
use Modules\Hris\Models\Room;
use Modules\Hris\Models\StaffProfile;
use Modules\Hris\Models\Unit;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $year = AcademicYear::updateOrCreate(
            ['code' => '2026/2027-GANJIL'],
            ['name' => 'Tahun Ajaran 2026/2027 Semester Ganjil', 'semester' => 'ganjil', 'start_date' => '2026-07-13', 'end_date' => '2026-12-20', 'is_active' => true]
        );

        $ipa = Unit::where('code', 'MIPA')->first();
        $r101 = Room::where('code', 'R-101')->first();
        $wali = StaffProfile::where('profession', 'wali_kelas')->first();

        $kelasXa = Classroom::updateOrCreate(
            ['code' => 'X-A-2026'],
            [
                'name' => 'Kelas X-A MIPA',
                'grade_level' => '10',
                'unit_id' => $ipa?->id,
                'room_id' => $r101?->id,
                'homeroom_staff_id' => $wali?->id,
                'academic_year_id' => $year->id,
                'capacity' => 36,
            ]
        );

        $mandiri = FundingSource::where('code', 'MANDIRI')->first();
        $pip = FundingSource::where('code', 'PIP')->first();

        $s1 = Student::updateOrCreate(
            ['nisn' => '0091234561'],
            ['nis' => '261001', 'name' => 'Ahmad Fauzan', 'birth_date' => '2010-05-14', 'gender' => 'L', 'grade_level' => '10', 'guardian_name' => 'Hendra Wijaya', 'guardian_phone' => '081290001122', 'funding_source_id' => $mandiri?->id]
        );
        $s2 = Student::updateOrCreate(
            ['nisn' => '0091234562'],
            ['nis' => '261002', 'name' => 'Nadia Putri Lestari', 'birth_date' => '2010-08-21', 'gender' => 'P', 'grade_level' => '10', 'guardian_name' => 'Sri Wahyuni', 'guardian_phone' => '081290003344', 'funding_source_id' => $pip?->id]
        );

        StudentEnrollment::updateOrCreate(['student_id' => $s1->id, 'academic_year_id' => $year->id], ['classroom_id' => $kelasXa->id, 'status' => 'active']);
        StudentEnrollment::updateOrCreate(['student_id' => $s2->id, 'academic_year_id' => $year->id], ['classroom_id' => $kelasXa->id, 'status' => 'active']);

        Subject::updateOrCreate(['code' => 'MTK-10'], ['name' => 'Matematika Lanjut', 'category' => 'wajib', 'credit_hours' => 4, 'kkm_score' => 75]);
        Subject::updateOrCreate(['code' => 'BIN-10'], ['name' => 'Bahasa Indonesia', 'category' => 'wajib', 'credit_hours' => 4, 'kkm_score' => 75]);
        Subject::updateOrCreate(['code' => 'INF-10'], ['name' => 'Informatika', 'category' => 'peminatan', 'credit_hours' => 3, 'kkm_score' => 78]);

        SchoolServiceCatalog::updateOrCreate(['code' => 'SRT-AKTIF'], ['name' => 'Surat Keterangan Siswa Aktif', 'category' => 'surat', 'fee_idr' => 0]);
        SchoolServiceCatalog::updateOrCreate(['code' => 'LGL-IJZ'], ['name' => 'Legalisir Ijazah / Rapor (10 Lembar)', 'category' => 'legalisir', 'fee_idr' => 25000]);
        SchoolServiceCatalog::updateOrCreate(['code' => 'ESK-ROB'], ['name' => 'Ekstrakurikuler Robotika & Coding', 'category' => 'ekstrakurikuler', 'fee_idr' => 50000]);
    }
}
