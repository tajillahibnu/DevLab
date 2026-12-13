<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Classroom;
use Modules\Academic\Models\ExamQuestionItem;
use Modules\Academic\Models\OnlineExam;
use Modules\Academic\Models\QuestionBank;
use Modules\Academic\Models\Student;
use Modules\Academic\Models\StudentAssessment;
use Modules\Academic\Models\Subject;
use Modules\Auth\Support\SchoolRbac;
use Modules\Billing\Models\FundingSource;
use Modules\Hris\Models\Unit;
use Modules\Inventory\Models\Item;
use Modules\License\Models\InstallationSetting;
use Modules\License\Models\SyncOutbox;
use Tests\TestCase;

class SekolahClientFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_print_lock_offline_es256_activation_replay_and_clock_rollback(): void
    {
        $tu = User::factory()->create(['role' => SchoolRbac::ROLE_KEPALA_SEKOLAH]);
        $unit = Unit::create(['code' => 'TU', 'name' => 'Tata Usaha', 'unit_type' => 'tata_usaha', 'queue_prefix' => 'T', 'floor_label' => 'Lantai 1']);
        $this->actingAs($tu);

        $this->patchJson('/api/license/config', [
            'school_name' => 'SMA Negeri Offline Test',
            'installation_uid' => 'SCH-TEST-OFFLINE',
            'connectivity_mode' => 'offline',
        ])->assertOk();

        $queueId = $this->postJson('/api/queues', ['unit_id' => $unit->id, 'visitor_name' => 'Wali Murid'])->assertCreated()->json('queue.id');

        // Print locked when unactivated
        $this->postJson('/api/print/document', [
            'document_type' => 'queue_ticket',
            'reference_id' => $queueId,
        ])->assertStatus(402);

        [$pubPem, $privPem] = $this->makeTestEs256Keys();

        // Offline rejects balance plan
        $balanceToken = $this->signToken([
            'sub' => 'SCH-TEST-OFFLINE',
            'seq' => 1,
            'plan' => 'balance',
            'package_code' => 'RPT-10',
            'quota' => 10,
            'iat' => now()->timestamp,
        ], $privPem, 'k1');

        $this->postJson('/api/license/activate-offline', [
            'signed_payload' => $balanceToken,
            'public_key_pem' => $pubPem,
        ])->assertStatus(422)->assertJsonValidationErrors('signed_payload');

        // Monthly plan succeeds
        $monthlyToken = $this->signToken([
            'sub' => 'SCH-TEST-OFFLINE',
            'seq' => 1,
            'plan' => 'monthly',
            'package_code' => 'SCH-30D',
            'iat' => now()->timestamp,
            'exp' => now()->addDays(30)->timestamp,
        ], $privPem, 'k1');

        $this->postJson('/api/license/activate-offline', [
            'signed_payload' => $monthlyToken,
            'public_key_pem' => $pubPem,
        ])->assertOk()->assertJsonPath('print_eligibility.allowed', true);

        $this->postJson('/api/print/document', [
            'document_type' => 'queue_ticket',
            'reference_id' => $queueId,
        ])->assertOk()
            ->assertJsonPath('document.title', 'KARTU ANTREAN TATA USAHA / PPDB')
            ->assertJsonPath('facility.name', 'SMA Negeri Offline Test');

        // Replay seq #1 rejected
        $this->postJson('/api/license/activate-offline', [
            'signed_payload' => $monthlyToken,
        ])->assertStatus(422)->assertJsonValidationErrors('signed_payload');

        // Clock rollback locks print
        InstallationSetting::firstOrFail()->update(['last_monotonic_ts' => now()->addHours(2)->timestamp]);
        $this->postJson('/api/print/document', [
            'document_type' => 'queue_ticket',
            'reference_id' => $queueId,
        ])->assertStatus(402)->assertJsonPath('print_eligibility.status', 'clock_tampered');
    }

    public function test_end_to_end_school_flow_with_idempotent_rapor_balance_deduction_inventory_and_spp_billing(): void
    {
        $kepsek = User::factory()->create(['role' => SchoolRbac::ROLE_KEPALA_SEKOLAH]);
        $guru = User::factory()->create(['role' => SchoolRbac::ROLE_GURU]);
        $sarpras = User::factory()->create(['role' => SchoolRbac::ROLE_PUSTAKAWAN_SARPRAS]);
        $bendahara = User::factory()->create(['role' => SchoolRbac::ROLE_BENDAHARA]);

        $year = AcademicYear::create(['code' => '2026/2027-G1', 'name' => '2026/2027 Ganjil', 'semester' => 'ganjil', 'is_active' => true]);
        $classroom = Classroom::create(['code' => 'X-A', 'name' => 'Kelas X-A', 'grade_level' => '10', 'academic_year_id' => $year->id]);
        $subject = Subject::create(['code' => 'MTK', 'name' => 'Matematika', 'category' => 'wajib', 'credit_hours' => 4, 'kkm_score' => 75]);
        $bos = FundingSource::create(['code' => 'BOS', 'name' => 'Subsidi BOS', 'scheme' => 'bos', 'discount_percent' => 50]);
        $student = Student::create(['nisn' => '0099887766', 'nis' => '2601', 'name' => 'Budi Pelajar', 'gender' => 'L', 'grade_level' => '10', 'funding_source_id' => $bos->id]);
        $item = Item::create(['sku' => 'BK-MTK', 'name' => 'Buku Matematika', 'category' => 'buku_perpus', 'unit_label' => 'eks', 'stock_qty' => 20, 'min_stock' => 5]);

        [$pubPem, $privPem] = $this->makeTestEs256Keys();

        $this->actingAs($kepsek);
        $this->patchJson('/api/license/config', [
            'installation_uid' => 'SCH-ONLINE-01',
            'connectivity_mode' => 'online',
            'public_key_pem' => $pubPem,
        ])->assertOk();

        $balanceToken = $this->signToken([
            'sub' => 'SCH-ONLINE-01',
            'seq' => 1,
            'plan' => 'balance',
            'package_code' => 'RPT-1',
            'quota' => 1,
            'iat' => now()->timestamp,
        ], $privPem, 'k1');

        $this->postJson('/api/license/activate-offline', ['signed_payload' => $balanceToken])
            ->assertOk()
            ->assertJsonPath('print_eligibility.local_balance', 1);

        // Guru records and finalizes rapor assessment -> deducts 1 quota idempotently
        $this->actingAs($guru);
        $this->postJson('/api/academic/assessments', [
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'subject_id' => $subject->id,
            'assessment_type' => 'rapor',
            'score' => 92,
            'teacher_note' => 'Sangat baik dalam pemecahan masalah.',
            'is_finalized' => true,
        ])->assertCreated()
            ->assertJsonPath('license_usage.deducted', true)
            ->assertJsonPath('license_usage.remaining_balance', 0);

        $this->assertSame(1, SyncOutbox::count());

        // Print locked because balance is now 0
        $this->postJson('/api/print/document', [
            'document_type' => 'student_rapor',
            'reference_id' => $student->id,
        ])->assertStatus(402)->assertJsonPath('print_eligibility.status', 'balance_exhausted');

        // Inventory receive & borrow
        $this->actingAs($sarpras);
        $this->postJson("/api/inventory/items/{$item->id}/batches", [
            'batch_number' => 'BOS-26',
            'qty' => 10,
        ])->assertCreated()->assertJsonPath('item.stock_qty', 30);

        $this->postJson("/api/inventory/items/{$item->id}/adjust", [
            'movement_type' => 'out_pinjam',
            'qty' => 2,
            'borrower_name' => 'Budi Pelajar',
        ])->assertCreated()->assertJsonPath('item.stock_qty', 28);

        // Billing SPP with BOS 50% discount + partial payment
        $this->actingAs($bendahara);
        $invRes = $this->postJson('/api/invoices/generate', [
            'student_id' => $student->id,
            'billing_period' => '2026-12',
            'items' => [
                ['item_type' => 'spp', 'description' => 'SPP Desember 2026', 'qty' => 1, 'unit_price_idr' => 400000],
            ],
        ])->assertCreated()
            ->assertJsonPath('invoice.covered_by_fund_idr', 200000)
            ->assertJsonPath('invoice.student_due_idr', 200000);

        $invoiceId = $invRes->json('invoice.id');
        $this->postJson("/api/invoices/{$invoiceId}/pay", [
            'amount_idr' => 100000,
            'payment_method' => 'qris',
        ])->assertOk()->assertJsonPath('invoice.status', 'partial');

        $this->postJson("/api/invoices/{$invoiceId}/settle-claim")
            ->assertOk()
            ->assertJsonPath('invoice.fund_claim_status', 'settled');
    }

    public function test_public_school_profile_ppdb_and_student_online_exam_flow(): void
    {
        $year = AcademicYear::create(['code' => '2026/2027-G1', 'name' => '2026/2027 Ganjil', 'semester' => 'ganjil', 'is_active' => true]);
        $classroom = Classroom::create(['code' => 'X-A', 'name' => 'Kelas X-A', 'grade_level' => '10', 'academic_year_id' => $year->id]);
        $subject = Subject::create(['code' => 'MTK', 'name' => 'Matematika', 'category' => 'wajib', 'credit_hours' => 4, 'kkm_score' => 75]);
        $student = Student::create([
            'nisn' => '0091122334',
            'nis' => '2699',
            'name' => 'Siti Pelajar',
            'birth_date' => '2010-03-15',
            'gender' => 'P',
            'grade_level' => '10',
        ]);

        // Public school profile endpoint works without login
        $this->getJson('/api/public/school-profile')
            ->assertOk()
            ->assertJsonPath('stats.students_total', 1);

        // Public PPDB inquiry creates reservation
        $this->postJson('/api/public/ppdb-inquiry', [
            'visitor_name' => 'Bapak Andi',
            'visitor_phone' => '08123456789',
            'reserved_date' => now()->addDay()->format('Y-m-d'),
            'slot_time' => '10:00',
        ])->assertCreated()->assertJsonPath('reservation.status', 'booked');

        // Online exam setup with reusable Bank Soal -> student login (NISN & Nilai Umum) -> answer -> submit -> leaderboard
        $guru = User::factory()->create(['role' => SchoolRbac::ROLE_GURU]);
        $this->actingAs($guru);

        $qb1 = QuestionBank::create([
            'question_code' => 'QB-MTK-1',
            'subject_id' => $subject->id,
            'target_level' => 'sd',
            'question_type' => 'pilihan_ganda',
            'question_text' => '2 + 3 = ?',
            'payload' => ['options' => ['A' => '4', 'B' => '5', 'C' => '6', 'D' => '7']],
            'answer_key' => ['correct_option' => 'B'],
            'default_points' => 50,
            'default_seconds' => 30,
        ]);
        $qb2 = QuestionBank::create([
            'question_code' => 'QB-MTK-2',
            'subject_id' => $subject->id,
            'target_level' => 'sd',
            'question_type' => 'benar_salah',
            'question_text' => '10 - 4 = 6 adalah benar.',
            'payload' => [],
            'answer_key' => ['correct_tf' => 'Benar'],
            'default_points' => 25,
            'default_seconds' => 30,
        ]);
        $qb3 = QuestionBank::create([
            'question_code' => 'QB-MTK-3',
            'subject_id' => $subject->id,
            'target_level' => 'sd',
            'question_type' => 'uraian',
            'question_text' => 'Jelaskan cara menghitung 2 + 3!',
            'payload' => ['rubric_guide' => '2 ditambah 3 sama dengan 5'],
            'answer_key' => [],
            'default_points' => 25,
            'default_seconds' => 90,
        ]);

        // Exam 1: per_exam (kuis), scores hidden during exam, linked NISN syncs to assessment_type = kuis after essay graded
        $examPerExam = OnlineExam::create([
            'exam_code' => 'UJN-MTK-SD',
            'title' => 'Kuis Matematika',
            'target_level' => 'sd',
            'subject_id' => $subject->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'assessment_type' => 'kuis',
            'timing_mode' => 'per_exam',
            'duration_minutes' => 30,
            'shuffle_questions' => false,
            'shuffle_options' => false,
            'allow_anonymous_nisn' => true,
            'token_code' => 'MTK99',
            'is_active' => true,
        ]);

        $it1 = ExamQuestionItem::create(['online_exam_id' => $examPerExam->id, 'question_id' => $qb1->id, 'order_num' => 1, 'points' => 50]);
        $it2 = ExamQuestionItem::create(['online_exam_id' => $examPerExam->id, 'question_id' => $qb2->id, 'order_num' => 2, 'points' => 25]);
        $it3 = ExamQuestionItem::create(['online_exam_id' => $examPerExam->id, 'question_id' => $qb3->id, 'order_num' => 3, 'points' => 25]);

        // Equalize points across 3 items sums strictly to 100 (34, 33, 33) then restore for subsequent score math
        $eqRes = $this->actingAs($guru)
            ->postJson("/api/academic/exams/{$examPerExam->id}/equalize-points")
            ->assertOk();
        $this->assertSame(100, collect($eqRes->json('items'))->sum('points'));
        $it1->refresh()->update(['points' => 50]);
        $it2->refresh()->update(['points' => 25]);
        $it3->refresh()->update(['points' => 25]);

        // Wrong token rejected
        $this->postJson('/api/public/exams/login', [
            'student_name' => 'Siti Pelajar',
            'nisn' => '0091122334',
            'token_code' => 'SALAH',
        ])->assertStatus(422)->assertJsonValidationErrors('token_code');

        // Valid login with NISN hides answer_key and hides score on per_exam
        $loginRes = $this->postJson('/api/public/exams/login', [
            'student_name' => 'Siti Pelajar',
            'nisn' => '0091122334',
            'token_code' => 'MTK99',
        ])->assertOk()
            ->assertJsonPath('student.name', 'Siti Pelajar')
            ->assertJsonPath('student.storage_mode', 'relasi_nisn')
            ->assertJsonPath('revealed_score', null)
            ->assertJsonCount(3, 'exam.questions');

        $this->assertArrayNotHasKey('answer_key', $loginRes->json('exam.questions.0'));
        $attemptCode = $loginRes->json('attempt.attempt_code');
        $attemptId = $loginRes->json('attempt.id');

        $this->postJson("/api/public/exams/attempts/{$attemptCode}/answer", [
            'item_id' => $it1->id,
            'answer_payload' => ['choice' => 'B'],
        ])->assertOk();

        $this->postJson("/api/public/exams/attempts/{$attemptCode}/submit", [
            'answers' => [
                $it2->id => ['tf' => 'Benar'],
                $it3->id => ['essay' => '2 + 3 = 5'],
            ],
        ])->assertOk()
            ->assertJsonPath('attempt.status', 'pending_review')
            ->assertJsonPath('attempt.objective_score', '100.00')
            ->assertJsonPath('attempt.essay_pending_count', 1);

        // Anonymous attempt (no NISN -> Nilai Umum) also allowed & appears on leaderboard
        $guestLogin = $this->postJson('/api/public/exams/login', [
            'student_name' => 'Tamu SD',
            'token_code' => 'MTK99',
        ])->assertOk()->assertJsonPath('student.storage_mode', 'nilai_umum');

        $guestCode = $guestLogin->json('attempt.attempt_code');
        $guestSubmit = $this->postJson("/api/public/exams/attempts/{$guestCode}/submit", [
            'answers' => [$it1->id => ['choice' => 'A']],
        ])->assertOk()
            ->assertJsonPath('leaderboard.total_participants', 2);

        $this->assertSame('Siti Pelajar', $guestSubmit->json('leaderboard.top.0.participant_name'));

        // Guru grades Siti's essay -> status becomes submitted & syncs to StudentAssessment('kuis')
        $essayAnswerId = $loginRes->json('exam.questions.2.attempt_answer_id');
        $this->actingAs($guru)
            ->postJson("/api/academic/exam-attempts/{$attemptId}/grade-essays", [
                'grades' => [
                    ['attempt_answer_id' => $essayAnswerId, 'teacher_score' => 25, 'teacher_comment' => 'Bagus!'],
                ],
            ])->assertOk()
            ->assertJsonPath('attempt.status', 'submitted')
            ->assertJsonPath('attempt.score', '100.00');

        $this->assertSame(
            100.0,
            (float) StudentAssessment::where('student_id', $student->id)
                ->where('assessment_type', 'kuis')
                ->value('score')
        );

        // Item analysis aggregates canonical correct/wrong & option distribution for classroom review
        $this->actingAs($guru)
            ->getJson("/api/academic/exams/{$examPerExam->id}/analysis")
            ->assertOk()
            ->assertJsonPath('summary.total_finished_attempts', 2)
            ->assertJsonPath('items.0.correct_count', 1)
            ->assertJsonPath('items.0.wrong_count', 1)
            ->assertJsonPath('items.0.option_distribution.B', 1)
            ->assertJsonPath('items.0.option_distribution.A', 1);

        // Exam 2: strict per_question mode reusing $qb1 & $qb2 with question_seconds_override
        $examPerQ = OnlineExam::create([
            'exam_code' => 'UJN-PERQ-SD',
            'title' => 'UTS Per Soal',
            'target_level' => 'sd',
            'subject_id' => $subject->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'assessment_type' => 'uts',
            'timing_mode' => 'per_question',
            'duration_minutes' => 5,
            'default_question_seconds' => 30,
            'allow_anonymous_nisn' => true,
            'token_code' => 'UTS55',
            'is_active' => true,
        ]);
        $pq1 = ExamQuestionItem::create(['online_exam_id' => $examPerQ->id, 'question_id' => $qb1->id, 'order_num' => 1, 'points' => 50, 'question_seconds_override' => 60]);
        $pq2 = ExamQuestionItem::create(['online_exam_id' => $examPerQ->id, 'question_id' => $qb2->id, 'order_num' => 2, 'points' => 50]);

        $pqLogin = $this->postJson('/api/public/exams/login', [
            'student_name' => 'Budi PerSoal',
            'token_code' => 'UTS55',
        ])->assertOk()
            ->assertJsonPath('revealed_score', 0)
            ->assertJsonPath('exam.questions.0.effective_seconds', 60);

        $pqCode = $pqLogin->json('attempt.attempt_code');
        $this->postJson("/api/public/exams/attempts/{$pqCode}/answer", [
            'item_id' => $pq1->id,
            'answer_payload' => ['choice' => 'B'],
        ])->assertOk();

        // Advance locks q1 and reveals cumulative score of completed questions (50/100)
        $this->postJson("/api/public/exams/attempts/{$pqCode}/advance", ['expired' => false])
            ->assertOk()
            ->assertJsonPath('attempt.current_question_order', 2)
            ->assertJsonPath('revealed_score', 50);

        // Trying to re-edit locked question 1 is rejected
        $this->postJson("/api/public/exams/attempts/{$pqCode}/answer", [
            'item_id' => $pq1->id,
            'answer_payload' => ['choice' => 'A'],
        ])->assertStatus(422);

        $this->postJson("/api/public/exams/attempts/{$pqCode}/answer", [
            'item_id' => $pq2->id,
            'answer_payload' => ['tf' => 'Benar'],
        ])->assertOk();

        // Advance from last question finalizes & reaches 100.00 + leaderboard
        $this->postJson("/api/public/exams/attempts/{$pqCode}/advance", ['expired' => false])
            ->assertOk()
            ->assertJsonPath('attempt.status', 'submitted')
            ->assertJsonPath('attempt.score', '100.00');

        // Editing $qb1 after attempts exist forks a new Bank Soal revision instead of mutating attempt history
        $this->actingAs($guru)
            ->patchJson("/api/academic/question-bank/{$qb1->id}", [
                'question_type' => 'pilihan_ganda',
                'question_text' => '2 + 4 = ?',
                'payload' => ['options' => ['A' => '5', 'B' => '6', 'C' => '7', 'D' => '8']],
                'answer_key' => ['correct_option' => 'B'],
            ])->assertOk()
            ->assertJsonPath('forked', true);

        // Inline Card Builder atomic sync: keeps existing $qb2, adds brand-new inline short-answer card, drops unused items
        $syncRes = $this->actingAs($guru)
            ->putJson("/api/academic/exams/{$examPerExam->id}/builder-sync", [
                'items' => [
                    [
                        'item_id' => $it2->id,
                        'question_id' => $qb2->id,
                        'question_type' => 'benar_salah',
                        'question_text' => $qb2->question_text,
                        'payload' => [],
                        'answer_key' => ['correct_tf' => 'Benar'],
                        'points' => 40,
                        'question_seconds_override' => 30,
                    ],
                    [
                        'item_id' => null,
                        'question_id' => null,
                        'question_type' => 'jawaban_singkat',
                        'question_text' => 'Keliling persegi 36 cm, berapa cm sisinya?',
                        'payload' => ['unit_suffix' => 'cm'],
                        'answer_key' => ['accepted_answers' => ['9']],
                        'points' => 60,
                        'question_seconds_override' => 45,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'exam.items')
            ->assertJsonPath('exam.items.0.question.answer_key.correct_tf', 'Benar')
            ->assertJsonPath('exam.items.1.question.answer_key.accepted_answers.0', '9');

        $this->assertSame(100, collect($syncRes->json('exam.items'))->sum('points'));

        // Admin exams endpoint includes answer_key on items for inline editor
        $adminExamsRes = $this->actingAs($guru)
            ->getJson('/api/academic/exams')
            ->assertOk();
        $syncedExamPayload = collect($adminExamsRes->json('exams'))->firstWhere('id', $examPerExam->id);
        $this->assertSame('Benar', $syncedExamPayload['items'][0]['question']['answer_key']['correct_tf']);

        // Rich Editor image upload + public serve & stimulus without stimulus_title
        Storage::fake('public');
        $uploadRes = $this->actingAs($guru)
            ->post('/api/academic/question-media', [
                'image' => UploadedFile::fake()->image('apel.png', 200, 120),
            ])
            ->assertCreated();
        $mediaUrl = $uploadRes->json('url');
        $this->assertStringStartsWith('/api/public/question-media/', $mediaUrl);
        $this->get($mediaUrl)->assertOk();

        $this->actingAs($guru)
            ->putJson("/api/academic/exams/{$examPerExam->id}/builder-sync", [
                'items' => [
                    [
                        'item_id' => null,
                        'question_id' => null,
                        'question_type' => 'benar_salah_stimulus',
                        'stimulus_title' => null,
                        'stimulus_story' => "<p>Perhatikan gambar berikut:</p><img src=\"{$mediaUrl}\" alt=\"apel\">",
                        'question_text' => '<p>Tentukan benar atau salah:</p>',
                        'payload' => ['stimulus_items' => [['id' => 's1', 'statement' => 'Ada apel di gambar.']]],
                        'answer_key' => ['stimulus_answers' => ['s1' => 'Benar']],
                        'points' => 100,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('exam.items.0.question.stimulus_title', null);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function makeTestEs256Keys(): array
    {
        $tmpConfig = tempnam(sys_get_temp_dir(), 'sch_test_');
        file_put_contents($tmpConfig, "[req]\ndistinguished_name=dn\n[dn]\n");
        $res = openssl_pkey_new([
            'config' => $tmpConfig,
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ]);
        openssl_pkey_export($res, $privPem, null, ['config' => $tmpConfig]);
        $details = openssl_pkey_get_details($res);
        @unlink($tmpConfig);

        return [$details['key'], $privPem];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function signToken(array $claims, string $privPem, string $kid): string
    {
        $enc = fn (string $raw) => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $header = $enc(json_encode(['alg' => 'ES256', 'typ' => 'SEKOLAH-LIC', 'kid' => $kid], JSON_THROW_ON_ERROR));
        $payload = $enc(json_encode($claims, JSON_THROW_ON_ERROR));
        $input = $header . '.' . $payload;
        openssl_sign($input, $sig, $privPem, OPENSSL_ALGO_SHA256);

        return $input . '.' . $enc($sig);
    }
}
