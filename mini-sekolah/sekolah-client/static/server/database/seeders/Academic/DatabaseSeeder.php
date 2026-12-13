<?php

namespace Database\Seeders\Academic;

use Illuminate\Database\Seeder;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Classroom;
use Modules\Academic\Models\ExamAttempt;
use Modules\Academic\Models\ExamAttemptAnswer;
use Modules\Academic\Models\ExamQuestionItem;
use Modules\Academic\Models\OnlineExam;
use Modules\Academic\Models\QuestionBank;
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

        $mtk = Subject::updateOrCreate(['code' => 'MTK-10'], ['name' => 'Matematika', 'category' => 'wajib', 'credit_hours' => 4, 'kkm_score' => 75]);
        $bin = Subject::updateOrCreate(['code' => 'BIN-10'], ['name' => 'Bahasa Indonesia', 'category' => 'wajib', 'credit_hours' => 4, 'kkm_score' => 75]);
        $ipaSub = Subject::updateOrCreate(['code' => 'IPA-SD'], ['name' => 'IPAS / Sains', 'category' => 'wajib', 'credit_hours' => 3, 'kkm_score' => 75]);
        Subject::updateOrCreate(['code' => 'INF-10'], ['name' => 'Informatika', 'category' => 'peminatan', 'credit_hours' => 3, 'kkm_score' => 78]);

        $kelas4a = Classroom::updateOrCreate(
            ['code' => '4-A-SD'],
            [
                'name' => 'Kelas 4-A SD',
                'grade_level' => '4',
                'unit_id' => $ipa?->id,
                'room_id' => $r101?->id,
                'homeroom_staff_id' => $wali?->id,
                'academic_year_id' => $year->id,
                'capacity' => 32,
            ]
        );

        $sd1 = Student::updateOrCreate(
            ['nisn' => '0134567891'],
            ['nis' => '260401', 'name' => 'Budi Santoso', 'birth_date' => '2016-04-12', 'gender' => 'L', 'grade_level' => '4', 'guardian_name' => 'Pak Santoso', 'funding_source_id' => $mandiri?->id]
        );
        $sd2 = Student::updateOrCreate(
            ['nisn' => '0134567892'],
            ['nis' => '260402', 'name' => 'Siti Aminah', 'birth_date' => '2016-07-19', 'gender' => 'P', 'grade_level' => '4', 'guardian_name' => 'Ibu Aminah', 'funding_source_id' => $pip?->id]
        );
        StudentEnrollment::updateOrCreate(['student_id' => $sd1->id, 'academic_year_id' => $year->id], ['classroom_id' => $kelas4a->id, 'status' => 'active']);
        StudentEnrollment::updateOrCreate(['student_id' => $sd2->id, 'academic_year_id' => $year->id], ['classroom_id' => $kelas4a->id, 'status' => 'active']);

        SchoolServiceCatalog::updateOrCreate(['code' => 'SRT-AKTIF'], ['name' => 'Surat Keterangan Siswa Aktif', 'category' => 'surat', 'fee_idr' => 0]);
        SchoolServiceCatalog::updateOrCreate(['code' => 'LGL-IJZ'], ['name' => 'Legalisir Ijazah / Rapor (10 Lembar)', 'category' => 'legalisir', 'fee_idr' => 25000]);
        SchoolServiceCatalog::updateOrCreate(['code' => 'ESK-ROB'], ['name' => 'Ekstrakurikuler Robotika & Coding', 'category' => 'ekstrakurikuler', 'fee_idr' => 50000]);

        // Reusable Bank Soal SD (5 tipe soal)
        $bankSeeds = [
            [
                'question_code' => 'SD-MTK-01',
                'subject_id' => $mtk->id,
                'target_level' => 'sd',
                'question_type' => 'pilihan_ganda',
                'illustration_key' => 'apples',
                'question_text' => 'Di keranjang kiri ada 4 apel merah. Di keranjang kanan ada 3 apel hijau. Berapa jumlah semua apel sekarang?',
                'payload' => ['options' => ['A' => '6 apel', 'B' => '7 apel', 'C' => '8 apel', 'D' => '9 apel']],
                'answer_key' => ['correct_option' => 'B'],
                'default_points' => 20,
                'default_seconds' => 40,
                'friendly_tip' => 'Hitung bersama ya: 4 apel + 3 apel = 7 apel!',
            ],
            [
                'question_code' => 'SD-MTK-02',
                'subject_id' => $mtk->id,
                'target_level' => 'sd',
                'question_type' => 'benar_salah_stimulus',
                'stimulus_title' => 'Cerita Kantin Sekolah Sehat',
                'stimulus_story' => 'Saat jam istirahat, Lani pergi ke kantin sekolah membawa uang Rp10.000. Ia membeli 1 kotak susu seharga Rp4.000 dan 2 roti isi seharga Rp2.500 per buah.',
                'question_text' => 'Berdasarkan cerita di atas, tentukan apakah tiap pernyataan berikut Benar atau Salah:',
                'payload' => [
                    'stimulus_items' => [
                        ['id' => 's1', 'statement' => 'Total harga 2 roti isi yang dibeli Lani adalah Rp5.000.', 'correct' => 'Benar'],
                        ['id' => 's2', 'statement' => 'Semua belanjaan Lani berjumlah Rp8.000.', 'correct' => 'Salah'],
                        ['id' => 's3', 'statement' => 'Sisa uang kembalian Lani adalah Rp1.000.', 'correct' => 'Benar'],
                    ],
                ],
                'answer_key' => ['stimulus_answers' => ['s1' => 'Benar', 's2' => 'Salah', 's3' => 'Benar']],
                'default_points' => 20,
                'default_seconds' => 75,
                'friendly_tip' => '2 roti = Rp5.000, total belanja = Rp9.000, kembalian = Rp1.000.',
            ],
            [
                'question_code' => 'SD-MTK-03',
                'subject_id' => $mtk->id,
                'target_level' => 'sd',
                'question_type' => 'benar_salah',
                'illustration_key' => 'shapes',
                'question_text' => 'Sebuah persegi memiliki sisi 5 cm. Benarkah keliling persegi tersebut adalah 20 cm?',
                'payload' => [],
                'answer_key' => ['correct_tf' => 'Benar'],
                'default_points' => 20,
                'default_seconds' => 40,
                'friendly_tip' => 'Keliling persegi = 4 × 5 cm = 20 cm.',
            ],
            [
                'question_code' => 'SD-MTK-04',
                'subject_id' => $mtk->id,
                'target_level' => 'sd',
                'question_type' => 'jawaban_singkat',
                'illustration_key' => 'coins',
                'question_text' => 'Rani membawa uang Rp5.000 lalu membeli buku seharga Rp3.000. Berapa rupiah sisa uang Rani?',
                'payload' => ['unit_suffix' => 'rupiah', 'placeholder' => 'Contoh: 2000'],
                'answer_key' => ['accepted_answers' => ['2000', '2.000', 'rp2000']],
                'default_points' => 20,
                'default_seconds' => 45,
                'friendly_tip' => 'Rp5.000 - Rp3.000 = Rp2.000.',
            ],
            [
                'question_code' => 'SD-MTK-05',
                'subject_id' => $mtk->id,
                'target_level' => 'sd',
                'question_type' => 'uraian',
                'question_text' => 'Edo memiliki 12 kelereng dan membagikannya sama rata kepada 3 temannya. Jelaskan berapa kelereng tiap teman dan cara menghitungnya!',
                'payload' => ['rubric_guide' => 'Tiap teman mendapat 4 kelereng karena 12 ÷ 3 = 4.', 'placeholder' => 'Tuliskan jawaban dan caramu di sini...'],
                'answer_key' => [],
                'default_points' => 20,
                'default_seconds' => 90,
                'friendly_tip' => 'Tuliskan hasil angka dan cara menghitung singkatnya.',
            ],
            [
                'question_code' => 'SD-BIN-01',
                'subject_id' => $bin->id,
                'target_level' => 'sd',
                'question_type' => 'benar_salah_stimulus',
                'stimulus_title' => 'Kisah Taman Baca Kelas 4',
                'stimulus_story' => 'Setiap hari Jumat pagi, Bima dan teman-temannya merapikan buku cerita di Taman Baca sekolah. Mereka mengembalikan buku sesuai warna labelnya.',
                'question_text' => 'Tentukan Benar atau Salah berdasarkan bacaan di atas:',
                'payload' => [
                    'stimulus_items' => [
                        ['id' => 'b1', 'statement' => 'Bima merapikan buku setiap hari Minggu pagi.', 'correct' => 'Salah'],
                        ['id' => 'b2', 'statement' => 'Buku dikembalikan sesuai warna labelnya.', 'correct' => 'Benar'],
                    ],
                ],
                'answer_key' => ['stimulus_answers' => ['b1' => 'Salah', 'b2' => 'Benar']],
                'default_points' => 25,
                'default_seconds' => 75,
                'friendly_tip' => 'Di cerita tertulis kegiatan dilakukan setiap hari Jumat pagi.',
            ],
            [
                'question_code' => 'SD-BIN-02',
                'subject_id' => $bin->id,
                'target_level' => 'sd',
                'question_type' => 'pilihan_ganda',
                'question_text' => 'Lawan kata (antonim) dari kata “RAJIN” adalah ...',
                'payload' => ['options' => ['A' => 'Pintar', 'B' => 'Malas', 'C' => 'Cepat', 'D' => 'Bersih']],
                'answer_key' => ['correct_option' => 'B'],
                'default_points' => 25,
                'default_seconds' => 35,
                'friendly_tip' => 'Lawan kata rajin adalah malas.',
            ],
            [
                'question_code' => 'SD-BIN-03',
                'subject_id' => $bin->id,
                'target_level' => 'sd',
                'question_type' => 'jawaban_singkat',
                'question_text' => 'Kata tanya untuk menanyakan tempat tinggal teman adalah "Di ..." (ketik 1 kata pelengkap).',
                'payload' => ['placeholder' => 'Ketik 1 kata...'],
                'answer_key' => ['accepted_answers' => ['mana', 'dimana', 'di mana']],
                'default_points' => 25,
                'default_seconds' => 35,
                'friendly_tip' => 'Gunakan kata tanya “Di mana”.',
            ],
            [
                'question_code' => 'SD-IPA-01',
                'subject_id' => $ipaSub->id,
                'target_level' => 'sd',
                'question_type' => 'pilihan_ganda',
                'illustration_key' => 'plant',
                'question_text' => 'Bagian tumbuhan di dalam tanah yang berfungsi menyerap air adalah ...',
                'payload' => ['options' => ['A' => 'Daun', 'B' => 'Bunga', 'C' => 'Akar', 'D' => 'Buah']],
                'answer_key' => ['correct_option' => 'C'],
                'default_points' => 50,
                'default_seconds' => 45,
                'friendly_tip' => 'Akar menyerap air dan zat hara dari dalam tanah.',
            ],
            [
                'question_code' => 'SD-IPA-02',
                'subject_id' => $ipaSub->id,
                'target_level' => 'sd',
                'question_type' => 'benar_salah',
                'question_text' => 'Ayam, bebek, dan burung berkembang biak dengan cara bertelur.',
                'payload' => [],
                'answer_key' => ['correct_tf' => 'Benar'],
                'default_points' => 50,
                'default_seconds' => 40,
                'friendly_tip' => 'Unggas berkembang biak dengan cara bertelur.',
            ],
        ];

        $bankModels = [];
        foreach ($bankSeeds as $seed) {
            $bankModels[$seed['question_code']] = QuestionBank::updateOrCreate(
                ['question_code' => $seed['question_code']],
                $seed
            );
        }

        // Paket Ujian 1: MTKSD (Per Ujian, Kuis, Acak Opsi, 5 tipe soal)
        $examMtk = OnlineExam::updateOrCreate(
            ['exam_code' => 'UJN-MTK-SD'],
            [
                'title' => 'Kuis Seru Matematika SD / MI',
                'target_level' => 'sd',
                'grade_label' => 'Kelas 3 - 5',
                'subject_id' => $mtk->id,
                'classroom_id' => $kelas4a->id,
                'academic_year_id' => $year->id,
                'assessment_type' => 'kuis',
                'timing_mode' => 'per_exam',
                'duration_minutes' => 30,
                'default_question_seconds' => null,
                'shuffle_questions' => false,
                'shuffle_options' => true,
                'allow_anonymous_nisn' => true,
                'token_code' => 'MTKSD',
                'is_active' => true,
                'notes' => 'Skor tampil setelah seluruh soal selesai dikumpulkan.',
            ]
        );
        if ($examMtk->items()->count() === 0) {
            foreach (['SD-MTK-01', 'SD-MTK-02', 'SD-MTK-03', 'SD-MTK-04', 'SD-MTK-05'] as $idx => $code) {
                $qb = $bankModels[$code];
                ExamQuestionItem::create([
                    'online_exam_id' => $examMtk->id,
                    'question_id' => $qb->id,
                    'order_num' => $idx + 1,
                    'points' => $qb->default_points,
                ]);
            }
        }

        // Paket Ujian 2: BINSD (Ketat Per Soal, UTS, Soal Stimulus dapat penyesuaian 75 detik!)
        $examBin = OnlineExam::updateOrCreate(
            ['exam_code' => 'UJN-BIN-SD'],
            [
                'title' => 'UTS Membaca & Kalimat Baik SD',
                'target_level' => 'sd',
                'grade_label' => 'Kelas 2 - 4',
                'subject_id' => $bin->id,
                'classroom_id' => $kelas4a->id,
                'academic_year_id' => $year->id,
                'assessment_type' => 'uts',
                'timing_mode' => 'per_question',
                'duration_minutes' => 10,
                'default_question_seconds' => 35,
                'shuffle_questions' => false,
                'shuffle_options' => true,
                'allow_anonymous_nisn' => true,
                'token_code' => 'BINSD',
                'is_active' => true,
                'notes' => 'Mode per soal: waktu habis lanjut otomatis ke soal berikutnya & skor bertambah tiap ganti soal.',
            ]
        );
        if ($examBin->items()->count() === 0) {
            $binCodes = ['SD-BIN-01', 'SD-BIN-02', 'SD-BIN-03'];
            foreach ($binCodes as $idx => $code) {
                $qb = $bankModels[$code];
                ExamQuestionItem::create([
                    'online_exam_id' => $examBin->id,
                    'question_id' => $qb->id,
                    'order_num' => $idx + 1,
                    'points' => $qb->default_points,
                    // Penyesuaian waktu khusus soal stimulus membaca (75s vs default 35s)
                    'question_seconds_override' => $code === 'SD-BIN-01' ? 75 : null,
                ]);
            }
        }

        // Paket Ujian 3: IPASD (UAS, Acak Soal, reuse Bank Soal IPA)
        $examIpa = OnlineExam::updateOrCreate(
            ['exam_code' => 'UJN-IPA-SD'],
            [
                'title' => 'UAS Mengenal Alam & Tumbuhan SD',
                'target_level' => 'sd',
                'grade_label' => 'Kelas 4 - 6',
                'subject_id' => $ipaSub->id,
                'classroom_id' => $kelas4a->id,
                'academic_year_id' => $year->id,
                'assessment_type' => 'uas',
                'timing_mode' => 'per_exam',
                'duration_minutes' => 25,
                'default_question_seconds' => null,
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'allow_anonymous_nisn' => true,
                'token_code' => 'IPASD',
                'is_active' => true,
                'notes' => 'Soal diacak untuk tiap siswa.',
            ]
        );
        if ($examIpa->items()->count() === 0) {
            foreach (['SD-IPA-01', 'SD-IPA-02'] as $idx => $code) {
                $qb = $bankModels[$code];
                ExamQuestionItem::create([
                    'online_exam_id' => $examIpa->id,
                    'question_id' => $qb->id,
                    'order_num' => $idx + 1,
                    'points' => $qb->default_points,
                ]);
            }
        }

        // Seed contoh leaderboard & antrean koreksi uraian pada MTKSD
        if (ExamAttempt::where('online_exam_id', $examMtk->id)->count() === 0) {
            $items = $examMtk->items()->with('question')->get();
            $attSiti = ExamAttempt::create([
                'attempt_code' => 'EXM-SEED-SITI',
                'online_exam_id' => $examMtk->id,
                'student_id' => $sd2->id,
                'participant_name' => $sd2->name,
                'submitted_nisn' => $sd2->nisn,
                'storage_mode' => 'relasi_nisn',
                'current_question_order' => 5,
                'started_at' => now()->subMinutes(12),
                'submitted_at' => now()->subMinutes(4),
                'duration_seconds' => 480,
                'objective_score' => 100,
                'manual_score' => 0,
                'score' => 80,
                'correct_count' => 4,
                'total_questions' => 5,
                'essay_pending_count' => 1,
                'status' => 'pending_review',
            ]);
            foreach ($items as $it) {
                $isEssay = $it->question->question_type === 'uraian';
                ExamAttemptAnswer::create([
                    'exam_attempt_id' => $attSiti->id,
                    'exam_question_item_id' => $it->id,
                    'question_id' => $it->question_id,
                    'display_order' => $it->order_num,
                    'answer_payload' => $isEssay
                        ? ['essay' => 'Masing-masing teman mendapat 4 kelereng karena 12 dibagi 3 sama dengan 4.']
                        : ['choice' => 'B'],
                    'is_locked' => true,
                    'is_correct' => $isEssay ? null : true,
                    'earned_points' => $isEssay ? 0 : $it->points,
                    'max_points' => $it->points,
                ]);
            }

            ExamAttempt::create([
                'attempt_code' => 'EXM-SEED-UMUM',
                'online_exam_id' => $examBin->id,
                'student_id' => null,
                'participant_name' => 'Rafi (Tamu)',
                'submitted_nisn' => null,
                'storage_mode' => 'nilai_umum',
                'current_question_order' => 3,
                'started_at' => now()->subMinutes(8),
                'submitted_at' => now()->subMinutes(5),
                'duration_seconds' => 180,
                'objective_score' => 100,
                'manual_score' => 0,
                'score' => 100,
                'correct_count' => 3,
                'total_questions' => 3,
                'essay_pending_count' => 0,
                'status' => 'submitted',
            ]);
        }
    }
}
