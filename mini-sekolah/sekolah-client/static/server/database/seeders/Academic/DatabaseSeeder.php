<?php

namespace Database\Seeders\Academic;

use Illuminate\Database\Seeder;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Classroom;
use Modules\Academic\Models\ExamQuestion;
use Modules\Academic\Models\OnlineExam;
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

        $mtk = Subject::updateOrCreate(['code' => 'MTK-10'], ['name' => 'Matematika Lanjut', 'category' => 'wajib', 'credit_hours' => 4, 'kkm_score' => 75]);
        Subject::updateOrCreate(['code' => 'BIN-10'], ['name' => 'Bahasa Indonesia', 'category' => 'wajib', 'credit_hours' => 4, 'kkm_score' => 75]);
        $inf = Subject::updateOrCreate(['code' => 'INF-10'], ['name' => 'Informatika', 'category' => 'peminatan', 'credit_hours' => 3, 'kkm_score' => 78]);

        SchoolServiceCatalog::updateOrCreate(['code' => 'SRT-AKTIF'], ['name' => 'Surat Keterangan Siswa Aktif', 'category' => 'surat', 'fee_idr' => 0]);
        SchoolServiceCatalog::updateOrCreate(['code' => 'LGL-IJZ'], ['name' => 'Legalisir Ijazah / Rapor (10 Lembar)', 'category' => 'legalisir', 'fee_idr' => 25000]);
        SchoolServiceCatalog::updateOrCreate(['code' => 'ESK-ROB'], ['name' => 'Ekstrakurikuler Robotika & Coding', 'category' => 'ekstrakurikuler', 'fee_idr' => 50000]);

        $examMtk = OnlineExam::updateOrCreate(
            ['exam_code' => 'UJN-MTK-10'],
            [
                'title' => 'Penilaian Akhir Semester — Matematika Lanjut X-A',
                'subject_id' => $mtk->id,
                'classroom_id' => $kelasXa->id,
                'academic_year_id' => $year->id,
                'duration_minutes' => 60,
                'token_code' => 'MTK2026',
                'is_active' => true,
                'notes' => 'Kerjakan dengan jujur dan teliti. Nilai otomatis tersimpan saat dikumpulkan.',
            ]
        );
        if ($examMtk->questions()->count() === 0) {
            $mtkQuestions = [
                ['Jika 2x + 6 = 18, berapakah nilai x?', '4', '6', '8', '12', 'B'],
                ['Hasil dari 3^2 + 4^2 adalah ...', '12', '18', '25', '49', 'C'],
                ['Diketahui fungsi f(x) = 3x - 2. Nilai f(5) adalah ...', '11', '13', '15', '17', 'B'],
                ['Gradien garis lurus dengan persamaan y = 4x - 7 adalah ...', '-7', '-4', '4', '7', 'C'],
                ['Akar kuadrat dari 144 ditambah 8 adalah ...', '18', '20', '22', '24', 'B'],
            ];
            foreach ($mtkQuestions as $idx => [$qText, $a, $b, $c, $d, $ans]) {
                ExamQuestion::create([
                    'online_exam_id' => $examMtk->id,
                    'order_num' => $idx + 1,
                    'question_text' => $qText,
                    'option_a' => $a,
                    'option_b' => $b,
                    'option_c' => $c,
                    'option_d' => $d,
                    'correct_option' => $ans,
                    'points' => 20,
                ]);
            }
        }

        $examInf = OnlineExam::updateOrCreate(
            ['exam_code' => 'UJN-INF-10'],
            [
                'title' => 'Evaluasi Harian — Informatika & Algoritma',
                'subject_id' => $inf->id,
                'classroom_id' => $kelasXa->id,
                'academic_year_id' => $year->id,
                'duration_minutes' => 45,
                'token_code' => 'INF2026',
                'is_active' => true,
                'notes' => 'Ujian berbasis komputer untuk materi struktur data & logika.',
            ]
        );
        if ($examInf->questions()->count() === 0) {
            $infQuestions = [
                ['Struktur data yang bekerja dengan prinsip LIFO (Last In, First Out) adalah ...', 'Queue', 'Stack', 'Tree', 'Graph', 'B'],
                ['Bilangan biner dari desimal 10 adalah ...', '1001', '1010', '1100', '1110', 'B'],
                ['Protokol standar untuk mengamankan komunikasi web dengan enkripsi TLS adalah ...', 'HTTP', 'FTP', 'HTTPS', 'SMTP', 'C'],
                ['Perintah SQL untuk mengambil data dari tabel bernama students adalah ...', 'GET * FROM students', 'SELECT * FROM students', 'PULL * FROM students', 'READ students', 'B'],
                ['Kompleksitas waktu pencarian biner (Binary Search) pada array terurut adalah ...', 'O(1)', 'O(log n)', 'O(n)', 'O(n^2)', 'B'],
            ];
            foreach ($infQuestions as $idx => [$qText, $a, $b, $c, $d, $ans]) {
                ExamQuestion::create([
                    'online_exam_id' => $examInf->id,
                    'order_num' => $idx + 1,
                    'question_text' => $qText,
                    'option_a' => $a,
                    'option_b' => $b,
                    'option_c' => $c,
                    'option_d' => $d,
                    'correct_option' => $ans,
                    'points' => 20,
                ]);
            }
        }
    }
}
