<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Classroom;
use Modules\Academic\Models\ExamQuestion;
use Modules\Academic\Models\OnlineExam;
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

        // Online exam setup & student login -> answer -> submit
        $exam = OnlineExam::create([
            'exam_code' => 'UJN-MTK',
            'title' => 'UAS Matematika',
            'subject_id' => $subject->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'duration_minutes' => 30,
            'token_code' => 'MTK99',
            'is_active' => true,
        ]);

        $q1 = ExamQuestion::create([
            'online_exam_id' => $exam->id,
            'order_num' => 1,
            'question_text' => '2 + 3 = ?',
            'option_a' => '4',
            'option_b' => '5',
            'option_c' => '6',
            'option_d' => '7',
            'correct_option' => 'B',
            'points' => 50,
        ]);
        $q2 = ExamQuestion::create([
            'online_exam_id' => $exam->id,
            'order_num' => 2,
            'question_text' => '10 - 4 = ?',
            'option_a' => '6',
            'option_b' => '5',
            'option_c' => '4',
            'option_d' => '3',
            'correct_option' => 'A',
            'points' => 50,
        ]);

        // Wrong token rejected
        $this->postJson('/api/public/exams/login', [
            'identifier' => '0091122334',
            'birth_date' => '2010-03-15',
            'token_code' => 'SALAH',
        ])->assertStatus(422)->assertJsonValidationErrors('token_code');

        // Valid login returns attempt and hides correct_option
        $loginRes = $this->postJson('/api/public/exams/login', [
            'identifier' => '0091122334',
            'birth_date' => '2010-03-15',
            'token_code' => 'MTK99',
        ])->assertOk()
            ->assertJsonPath('student.name', 'Siti Pelajar')
            ->assertJsonCount(2, 'exam.questions');

        $this->assertArrayNotHasKey('correct_option', $loginRes->json('exam.questions.0'));
        $attemptCode = $loginRes->json('attempt.attempt_code');

        $this->postJson("/api/public/exams/attempts/{$attemptCode}/answer", [
            'question_id' => $q1->id,
            'selected_option' => 'B',
        ])->assertOk();

        $this->postJson("/api/public/exams/attempts/{$attemptCode}/submit", [
            'answers' => [$q2->id => 'A'],
        ])->assertOk()
            ->assertJsonPath('attempt.status', 'submitted')
            ->assertJsonPath('attempt.correct_count', 2)
            ->assertJsonPath('passed', true);

        $this->assertSame(100.0, (float) StudentAssessment::where('student_id', $student->id)->value('score'));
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
