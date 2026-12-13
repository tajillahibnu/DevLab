<?php

namespace Tests\Feature;

use Modules\His\Models\Encounter;
use Modules\Queue\Models\Queue;

use Modules\License\Models\InstallationSetting;
use Modules\Billing\Models\Insurer;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemBatch;
use Modules\His\Models\Patient;
use Modules\Queue\Models\QueueChannel;
use Modules\Queue\Models\Reservation;
use Modules\Hris\Models\Room;
use Modules\His\Models\ServiceCatalog;
use Modules\Hris\Models\StaffProfile;
use Modules\License\Models\SyncOutbox;
use Modules\Hris\Models\Unit;
use App\Models\User;
use Modules\Auth\Support\HospitalRbac;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimrsClientFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_print_lock_offline_es256_activation_replay_and_clock_rollback(): void
    {
        $admin = User::factory()->create(['role' => HospitalRbac::ROLE_ADMIN_RS]);
        $unit = Unit::create(['code' => 'UMUM', 'name' => 'Poli Umum', 'unit_type' => 'poli', 'queue_prefix' => 'A', 'floor_label' => 'Lt 1']);
        $this->actingAs($admin);

        // Configure offline installation
        $this->patchJson('/api/license/config', [
            'facility_name' => 'RS Offline Test',
            'installation_uid' => 'INST-TEST-OFFLINE',
            'connectivity_mode' => 'offline',
        ])->assertOk();

        // Take queue
        $queueId = $this->postJson('/api/queues', ['unit_id' => $unit->id])->assertCreated()->json('queue.id');

        // Print locked when unactivated
        $this->postJson('/api/print/document', [
            'document_type' => 'queue_ticket',
            'reference_id' => $queueId,
        ])->assertStatus(402);

        [$pubPem, $privPem] = $this->makeTestEs256Keys();

        // Offline rejects balance plan
        $balanceToken = $this->signToken([
            'sub' => 'INST-TEST-OFFLINE',
            'seq' => 1,
            'plan' => 'balance',
            'package_code' => 'SALDO-10',
            'quota' => 10,
            'iat' => now()->timestamp,
        ], $privPem, 'k1');

        $this->postJson('/api/license/activate-offline', [
            'signed_payload' => $balanceToken,
            'public_key_pem' => $pubPem,
        ])->assertStatus(422)->assertJsonValidationErrors('signed_payload');

        // Monthly plan succeeds
        $monthlyToken = $this->signToken([
            'sub' => 'INST-TEST-OFFLINE',
            'seq' => 1,
            'plan' => 'monthly',
            'package_code' => 'MONTHLY-30D',
            'iat' => now()->timestamp,
            'exp' => now()->addDays(30)->timestamp,
        ], $privPem, 'k1');

        $this->postJson('/api/license/activate-offline', [
            'signed_payload' => $monthlyToken,
            'public_key_pem' => $pubPem,
        ])->assertOk()->assertJsonPath('print_eligibility.allowed', true);

        // Print now succeeds with facility header
        $this->postJson('/api/print/document', [
            'document_type' => 'queue_ticket',
            'reference_id' => $queueId,
        ])->assertOk()
            ->assertJsonPath('document.title', 'KARTU ANTREAN PASIEN')
            ->assertJsonPath('facility.name', 'RS Offline Test');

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

    public function test_end_to_end_clinical_flow_with_idempotent_soap_balance_deduction_and_print_lock(): void
    {
        $admin = User::factory()->create(['role' => HospitalRbac::ROLE_ADMIN_RS]);
        $dokter = User::factory()->create(['role' => HospitalRbac::ROLE_DOKTER]);
        $farmasi = User::factory()->create(['role' => HospitalRbac::ROLE_FARMASI]);
        $kasir = User::factory()->create(['role' => HospitalRbac::ROLE_KASIR]);

        $unit = Unit::create(['code' => 'UMUM', 'name' => 'Poli Umum', 'unit_type' => 'poli', 'queue_prefix' => 'A', 'floor_label' => 'Lt 1']);
        $drProfile = StaffProfile::create(['unit_id' => $unit->id, 'employee_code' => 'DR-1', 'name' => 'dr. Test', 'profession' => 'dokter']);
        $patient = Patient::create(['mrn' => 'RM-000001', 'name' => 'Budi', 'gender' => 'L']);
        $item = Item::create(['sku' => 'PCT', 'name' => 'Paracetamol', 'category' => 'medicine', 'unit_label' => 'tab', 'stock_qty' => 20, 'min_stock' => 5, 'sell_price_idr' => 2000]);

        [$pubPem, $privPem] = $this->makeTestEs256Keys();

        $this->actingAs($admin);
        $this->patchJson('/api/license/config', [
            'installation_uid' => 'INST-ONLINE-01',
            'connectivity_mode' => 'online',
            'monitoring_base_url' => 'http://127.0.0.1:9999', // Unreachable intentionally to test offline-resilient outbox
            'api_token' => 'inst_token_abc',
        ])->assertOk();

        $balanceToken = $this->signToken([
            'sub' => 'INST-ONLINE-01',
            'seq' => 1,
            'plan' => 'balance',
            'package_code' => 'SALDO-1',
            'quota' => 1,
            'iat' => now()->timestamp,
        ], $privPem, 'k1');

        $this->postJson('/api/license/activate-offline', [
            'signed_payload' => $balanceToken,
            'public_key_pem' => $pubPem,
        ])->assertOk()->assertJsonPath('setting.local_balance', 1);

        $encounterId = $this->postJson('/api/encounters', [
            'patient_id' => $patient->id,
            'unit_id' => $unit->id,
            'doctor_id' => $drProfile->id,
            'chief_complaint' => 'Demam 2 hari',
        ])->assertCreated()->json('encounter.id');

        // Draft SOAP does not deduct balance
        $this->actingAs($dokter);
        $this->postJson("/api/encounters/{$encounterId}/soap", [
            'subjective' => 'Demam sejak kemarin',
            'finalize' => false,
        ])->assertOk()->assertJsonPath('print_eligibility.local_balance', 1);

        // Finalize SOAP deducts balance 1 -> 0 and queues outbox without failing on unreachable monitoring server
        $this->postJson("/api/encounters/{$encounterId}/soap", [
            'subjective' => 'Demam 2 hari',
            'objective' => 'Suhu 38.5C',
            'assessment' => 'Febris',
            'plan' => 'Paracetamol 3x1',
            'finalize' => true,
        ])->assertOk()->assertJsonPath('print_eligibility.local_balance', 0);

        // Addendum/re-save SOAP on the same encounter does not double-deduct
        $this->postJson("/api/encounters/{$encounterId}/soap", [
            'subjective' => 'Demam 2 hari (revisi catatan)',
            'objective' => 'Suhu 38.5C',
            'assessment' => 'Febris',
            'plan' => 'Paracetamol 3x1 + istirahat',
            'finalize' => true,
        ])->assertOk()->assertJsonPath('print_eligibility.local_balance', 0);

        $this->assertSame(1, SyncOutbox::count());

        // Doctor creates prescription -> Farmasi dispenses
        $rxId = $this->postJson('/api/prescriptions', [
            'encounter_id' => $encounterId,
            'items' => [['item_id' => $item->id, 'qty' => 5, 'dosage_instruction' => '3x1 sesudah makan']],
        ])->assertCreated()->json('prescription.id');

        $this->actingAs($farmasi);
        $this->postJson("/api/prescriptions/{$rxId}/verify", [
            'benar_pasien' => true,
            'benar_obat' => true,
            'benar_dosis' => true,
            'benar_rute' => true,
            'benar_waktu' => true,
            'bebas_alergi_interaksi' => true,
        ])->assertOk();
        $this->postJson("/api/prescriptions/{$rxId}/dispense")->assertOk();
        $this->assertSame(15, $item->fresh()->stock_qty);

        // Kasir generates & pays invoice (100,000 + 5*2,000 + 2,000 embalase = 112,000)
        $this->actingAs($kasir);
        $invoice = $this->postJson('/api/invoices/generate', [
            'encounter_id' => $encounterId,
            'consultation_fee_idr' => 100000,
        ])->assertCreated()->json('invoice');

        $this->assertSame(112000, $invoice['total_idr']);

        $this->postJson("/api/invoices/{$invoice['id']}/pay", [
            'payment_method' => 'cash',
            'paid_idr' => 112000,
        ])->assertOk()->assertJsonPath('invoice.status', 'paid');

        // Printing receipt is locked because balance reached 0!
        $this->postJson('/api/print/document', [
            'document_type' => 'billing_receipt',
            'reference_id' => $invoice['id'],
        ])->assertStatus(402);
    }

    public function test_hris_staff_credentials_schedules_practicing_quota_and_attendance(): void
    {
        $hrd = User::factory()->create(['role' => HospitalRbac::ROLE_HRD]);
        $dokterRoleUser = User::factory()->create(['role' => HospitalRbac::ROLE_DOKTER]);
        $unit = Unit::create(['code' => 'ANAK', 'name' => 'Poli Anak', 'unit_type' => 'poli', 'queue_prefix' => 'K', 'floor_label' => 'Lt 2']);

        $this->actingAs($hrd);

        // Update official facility profile for print headers
        $this->patchJson('/api/hris/facility', [
            'facility_name' => 'RS Ibu & Anak Harapan',
            'facility_address' => 'Jl. Mawar 99',
            'facility_phone' => '021-998877',
            'facility_timezone' => 'WIB',
            'receipt_footer' => 'Terima kasih',
        ])->assertOk()->assertJsonPath('facility.facility_name', 'RS Ibu & Anak Harapan');

        // Create doctor with atomic login account + expiring STR + valid SIP
        $staffRes = $this->postJson('/api/hris/staff', [
            'employee_code' => 'DR-ANAK-01',
            'name' => 'dr. Maya Sp.A',
            'profession' => 'dokter',
            'specialization' => 'Anak',
            'unit_id' => $unit->id,
            'str_number' => 'STR-01',
            'str_expires_at' => now()->addDays(20)->toDateString(),
            'sip_number' => 'SIP-01',
            'sip_expires_at' => now()->addYear()->toDateString(),
            'email' => 'maya.spa@rs.id',
            'employment_type' => 'tetap',
            'create_login' => true,
            'login_password' => 'password123',
            'login_role' => HospitalRbac::ROLE_DOKTER,
        ])->assertCreated();

        $doctorId = $staffRes->json('staff.id');
        $this->assertSame('expiring_soon', $staffRes->json('staff.str_status'));
        $this->assertSame('valid', $staffRes->json('staff.sip_status'));
        $this->assertSame('maya.spa@rs.id', $staffRes->json('staff.user.email'));

        // Create shift & schedule for today's ISO weekday
        $shiftId = $this->postJson('/api/hris/shifts', [
            'code' => 'PAGI',
            'name' => 'Shift Pagi',
            'start_time' => '07:00',
            'end_time' => '14:00',
        ])->assertCreated()->json('shift.id');

        $todayIso = now()->isoWeekday();
        $this->postJson('/api/hris/schedules', [
            'staff_id' => $doctorId,
            'unit_id' => $unit->id,
            'shift_id' => $shiftId,
            'day_of_week' => $todayIso,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'quota_per_session' => 15,
        ])->assertCreated();

        // Overlapping schedule on same day rejected
        $this->postJson('/api/hris/schedules', [
            'staff_id' => $doctorId,
            'unit_id' => $unit->id,
            'day_of_week' => $todayIso,
            'start_time' => '10:00',
            'end_time' => '13:00',
            'quota_per_session' => 10,
        ])->assertStatus(422)->assertJsonValidationErrors('start_time');

        // Attendance check-in and check-out
        $attId = $this->postJson('/api/hris/attendances/check-in', [
            'staff_id' => $doctorId,
            'shift_id' => $shiftId,
            'status' => 'present',
        ])->assertCreated()->json('attendance.id');

        $this->postJson("/api/hris/attendances/{$attId}/check-out")
            ->assertOk()
            ->assertJsonPath('attendance.status', 'present');

        // Practicing doctors endpoint reports remaining quota cleanly
        $this->actingAs($dokterRoleUser);
        $this->getJson("/api/hris/practicing-doctors?unit_id={$unit->id}")
            ->assertOk()
            ->assertJsonCount(1, 'practicing_doctors')
            ->assertJsonPath('practicing_doctors.0.remaining_quota', 15);
    }

    public function test_shared_room_schedule_reservation_expiry_release_kiosk_and_initial_assessment(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(8));

        $admin = User::factory()->create(['role' => HospitalRbac::ROLE_ADMIN_RS]);
        $perawat = User::factory()->create(['role' => HospitalRbac::ROLE_PERAWAT]);
        $dokter = User::factory()->create(['role' => HospitalRbac::ROLE_DOKTER]);

        $unitAdmisi = Unit::create(['code' => 'ADM', 'name' => 'Admisi', 'unit_type' => 'poli', 'queue_prefix' => 'U', 'floor_label' => 'Lt 1']);
        $unitPoli = Unit::create(['code' => 'UMUM', 'name' => 'Poli Umum', 'unit_type' => 'poli', 'queue_prefix' => 'A', 'floor_label' => 'Lt 1']);
        $room1 = Room::create(['code' => 'R1', 'name' => 'Ruang Praktik 1', 'floor_label' => 'Lt 1', 'room_type' => 'consultation']);

        $dr1 = StaffProfile::create(['unit_id' => $unitPoli->id, 'employee_code' => 'DR-A', 'name' => 'dr. Alpha', 'profession' => 'dokter']);
        $dr2 = StaffProfile::create(['unit_id' => $unitPoli->id, 'employee_code' => 'DR-B', 'name' => 'dr. Beta', 'profession' => 'dokter']);

        $chGeneral = QueueChannel::create([
            'code' => 'UMUM', 'name' => 'Antrian Umum', 'category' => 'general', 'prefix' => 'U',
            'unit_id' => $unitAdmisi->id, 'requires_identity' => false, 'requires_doctor_schedule' => false,
        ]);
        $chConsult = QueueChannel::create([
            'code' => 'KONSUL', 'name' => 'Konsultasi Poli', 'category' => 'consultation', 'prefix' => 'A',
            'unit_id' => $unitPoli->id, 'requires_identity' => true, 'requires_doctor_schedule' => true,
        ]);

        $patient = Patient::create([
            'mrn' => 'RM-000100',
            'nik' => '3174011405900099',
            'bpjs_number' => '0009998887771',
            'name' => 'Siti Aminah',
            'birth_date' => '1990-05-14',
            'gender' => 'P',
        ]);

        $this->actingAs($admin);
        $todayIso = now()->isoWeekday();
        $todayDate = now()->toDateString();

        // Schedule Dr 1 at 08:00-12:00 in Room 1 (1 reservation, 1 walkin)
        $sched1Id = $this->postJson('/api/hris/schedules', [
            'staff_id' => $dr1->id,
            'unit_id' => $unitPoli->id,
            'room_id' => $room1->id,
            'day_of_week' => $todayIso,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'reservation_quota' => 1,
            'walkin_quota' => 1,
            'reservation_grace_minutes' => 30,
        ])->assertCreated()->json('schedule.id');

        // Overlapping room time for Dr 2 fails
        $this->postJson('/api/hris/schedules', [
            'staff_id' => $dr2->id,
            'unit_id' => $unitPoli->id,
            'room_id' => $room1->id,
            'day_of_week' => $todayIso,
            'start_time' => '10:00',
            'end_time' => '13:00',
            'reservation_quota' => 1,
            'walkin_quota' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('room_id');

        // Different hour in the same Room 1 succeeds
        $this->postJson('/api/hris/schedules', [
            'staff_id' => $dr2->id,
            'unit_id' => $unitPoli->id,
            'room_id' => $room1->id,
            'day_of_week' => $todayIso,
            'start_time' => '14:00',
            'end_time' => '18:00',
            'reservation_quota' => 1,
            'walkin_quota' => 1,
        ])->assertCreated();

        // General Kiosk queue works without NIK/RM/BPJS
        $this->postJson('/api/public/kiosk-take', [
            'queue_channel_id' => $chGeneral->id,
        ])->assertCreated()->assertJsonPath('queue.queue_number', 'U-001');

        // Kiosk consultation requires identity & doctor schedule
        $this->postJson('/api/public/kiosk-take', [
            'queue_channel_id' => $chConsult->id,
        ])->assertStatus(422);

        // Kiosk lookup by BPJS masks name, then verifies DOB
        $lookup = $this->postJson('/api/public/kiosk-lookup', ['identifier' => '0009998887771'])
            ->assertOk()
            ->assertJsonPath('masked_name', 'Si** Am****');

        $this->postJson('/api/public/kiosk-verify', [
            'patient_id' => $lookup->json('patient_id'),
            'birth_date' => '1990-05-14',
        ])->assertOk()->assertJsonPath('patient.name', 'Siti Aminah');

        // Create reservation (1 slot)
        $resId = $this->postJson('/api/reservations', [
            'patient_id' => $patient->id,
            'doctor_schedule_id' => $sched1Id,
            'reservation_date' => $todayDate,
            'slot_time' => '09:00',
        ])->assertCreated()->json('reservation.id');

        // Kiosk takes the 1 walk-in slot
        $this->postJson('/api/public/kiosk-take', [
            'queue_channel_id' => $chConsult->id,
            'patient_id' => $patient->id,
            'doctor_schedule_id' => $sched1Id,
        ])->assertCreated()->assertJsonPath('queue.queue_number', 'A-001');

        // Second Kiosk walk-in fails because walk-in quota (1) is full and reservation is still active
        $this->postJson('/api/public/kiosk-take', [
            'queue_channel_id' => $chConsult->id,
            'patient_id' => $patient->id,
            'doctor_schedule_id' => $sched1Id,
        ])->assertStatus(422);

        // Simulate reservation missing deadline -> lazy expiration releases slot to Kiosk!
        Reservation::where('id', $resId)->update(['checkin_deadline_at' => now()->subMinutes(10)]);

        $this->postJson("/api/reservations/{$resId}/check-in")->assertStatus(422);
        $this->assertSame('expired', Reservation::findOrFail($resId)->status);

        // Now Kiosk can claim the released reservation slot!
        $this->postJson('/api/public/kiosk-take', [
            'queue_channel_id' => $chConsult->id,
            'patient_id' => $patient->id,
            'doctor_schedule_id' => $sched1Id,
        ])->assertCreated()->assertJsonPath('queue.queue_number', 'A-002');

        // Enforce Initial Assessment before SOAP finalization when enabled
        $this->patchJson('/api/hris/facility', [
            'facility_name' => 'RS Test',
            'facility_timezone' => 'WIB',
            'require_initial_assessment_before_soap' => true,
        ])->assertOk();

        $encId = $this->postJson('/api/encounters', [
            'patient_id' => $patient->id,
            'unit_id' => $unitPoli->id,
            'doctor_schedule_id' => $sched1Id,
        ])->assertCreated()->json('encounter.id');

        $this->actingAs($dokter);
        $this->postJson("/api/encounters/{$encId}/soap", [
            'subjective' => 'Batuk',
            'finalize' => true,
        ])->assertStatus(422)->assertJsonValidationErrors('initial_assessment');

        // Nurse records initial assessment (auto BMI 170cm / 68kg = 23.5)
        $this->actingAs($perawat);
        $this->postJson("/api/encounters/{$encId}/assessment", [
            'height_cm' => 170,
            'weight_kg' => 68,
            'systolic_bp' => 120,
            'diastolic_bp' => 80,
            'chief_complaint' => 'Batuk kering 3 hari',
        ])->assertOk()
            ->assertJsonPath('assessment.bmi', 23.5)
            ->assertJsonPath('encounter.status', 'ready_for_doctor');

        // Now doctor finalizes SOAP cleanly
        $this->actingAs($dokter);
        $this->postJson("/api/encounters/{$encId}/soap", [
            'subjective' => 'Batuk kering 3 hari',
            'objective' => 'Faring hiperemis',
            'assessment' => 'ISPA',
            'plan' => 'Simptomatik',
            'finalize' => true,
        ])->assertOk()->assertJsonPath('encounter.status', 'completed');
    }

    public function test_service_catalog_fefo_batches_racikan_verification_and_two_insurance_billing_modes(): void
    {
        $admin = User::factory()->create(['role' => HospitalRbac::ROLE_ADMIN_RS]);
        $dokter = User::factory()->create(['role' => HospitalRbac::ROLE_DOKTER]);
        $farmasi = User::factory()->create(['role' => HospitalRbac::ROLE_FARMASI]);
        $kasir = User::factory()->create(['role' => HospitalRbac::ROLE_KASIR]);

        $unitPoli = Unit::create(['code' => 'UMUM', 'name' => 'Poli Umum', 'unit_type' => 'poli', 'queue_prefix' => 'A', 'floor_label' => 'Lt 1']);
        $unitLab = Unit::create(['code' => 'LAB', 'name' => 'Laboratorium', 'unit_type' => 'poli', 'queue_prefix' => 'L', 'floor_label' => 'Lt 1']);
        $chLab = QueueChannel::create([
            'code' => 'LAB-Q', 'name' => 'Antrian Lab', 'category' => 'supporting', 'prefix' => 'L',
            'unit_id' => $unitLab->id, 'requires_identity' => true, 'requires_doctor_schedule' => false,
        ]);

        $patient = Patient::create(['mrn' => 'RM-000200', 'name' => 'Andi Wijaya', 'gender' => 'L']);

        $this->actingAs($admin);
        // 1. Master Layanan (Lab with auto-queue + Procedure)
        $labServiceId = $this->postJson('/api/services', [
            'code' => 'LAB-DL',
            'name' => 'Darah Lengkap',
            'category' => 'laboratory',
            'unit_id' => $unitLab->id,
            'queue_channel_id' => $chLab->id,
            'facility_fee_idr' => 80000,
            'doctor_fee_idr' => 20000,
        ])->assertCreated()->json('service.id');

        $encId = $this->postJson('/api/encounters', [
            'patient_id' => $patient->id,
            'unit_id' => $unitPoli->id,
        ])->assertCreated()->json('encounter.id');

        // 2. Doctor orders Lab service -> auto-creates supporting queue L-001
        $this->actingAs($dokter);
        $svcOrder = $this->postJson("/api/encounters/{$encId}/services", [
            'service_id' => $labServiceId,
            'qty' => 1,
        ])->assertCreated();
        $this->assertSame('L-001', $svcOrder->json('order.supporting_queue.queue_number'));

        $this->postJson('/api/encounter-services/' . $svcOrder->json('order.id') . '/complete', [
            'result_notes' => 'Hb 13.5, Leukosit 7800',
        ])->assertOk()->assertJsonPath('order.status', 'completed');

        // 3. Indonesian pharmacy item + Expired / Near / Far batches (FEFO test)
        $this->actingAs($farmasi);
        $medRes = $this->postJson('/api/inventory/items', [
            'sku' => 'OBT-CEFIX',
            'name' => 'Cefixime 100mg',
            'category' => 'medicine',
            'drug_class' => 'keras',
            'dosage_form' => 'kapsul',
            'strength' => '100 mg',
            'unit_label' => 'kapsul',
            'stock_qty' => 0,
            'min_stock' => 10,
            'sell_price_idr' => 10000,
        ])->assertCreated();
        $medId = $medRes->json('item.id');

        // Expired batch must be ignored by FEFO
        $this->postJson("/api/inventory/items/{$medId}/batches", [
            'batch_no' => 'B-EXP',
            'expired_at' => now()->subDays(2)->toDateString(),
            'qty' => 10,
        ])->assertCreated();

        $bNear = $this->postJson("/api/inventory/items/{$medId}/batches", [
            'batch_no' => 'B-NEAR',
            'expired_at' => now()->addDays(15)->toDateString(),
            'qty' => 3,
        ])->assertCreated()->json('batch.id');

        $bFar = $this->postJson("/api/inventory/items/{$medId}/batches", [
            'batch_no' => 'B-FAR',
            'expired_at' => now()->addMonths(6)->toDateString(),
            'qty' => 10,
        ])->assertCreated()->json('batch.id');

        // 4. Doctor prescribes compound/racikan consuming 5 capsules of Cefixime
        $this->actingAs($dokter);
        $rxId = $this->postJson('/api/prescriptions', [
            'encounter_id' => $encId,
            'items' => [[
                'is_compound' => true,
                'compound_name' => 'Puyer Infeksi Anak',
                'qty' => 10,
                'compound_unit' => 'Bungkus',
                'dosage_instruction' => '2x1 bungkus',
                'ingredients' => [['item_id' => $medId, 'qty' => 5]],
            ]],
        ])->assertCreated()->json('prescription.id');

        // Dispense blocked before 7-Benar pharmacist verification
        $this->actingAs($farmasi);
        $this->postJson("/api/prescriptions/{$rxId}/dispense")
            ->assertStatus(422)
            ->assertJsonValidationErrors('verification');

        $this->postJson("/api/prescriptions/{$rxId}/verify", [
            'benar_pasien' => true,
            'benar_obat' => true,
            'benar_dosis' => true,
            'benar_rute' => true,
            'benar_waktu' => true,
            'bebas_alergi_interaksi' => true,
        ])->assertOk();

        $this->postJson("/api/prescriptions/{$rxId}/dispense")->assertOk();

        // Verify FEFO skipped B-EXP, emptied B-NEAR (3->0), and took 2 from B-FAR (10->8)
        $this->assertSame(0, ItemBatch::findOrFail($bNear)->qty_remaining);
        $this->assertSame(8, ItemBatch::findOrFail($bFar)->qty_remaining);

        // 5. Billing with 2 Insurance Types (direct_deduct vs reimburse) & partial payments
        $this->actingAs($kasir);
        $insCashlessId = $this->postJson('/api/insurers', [
            'code' => 'CASHLESS-80',
            'name' => 'Asuransi Cashless 80%',
            'insurer_type' => 'private_insurance',
            'default_claim_type' => 'direct_deduct',
            'coverage_mode' => 'percentage',
            'coverage_value' => 80,
        ])->assertCreated()->json('insurer.id');

        // Total = Lab (100,000) + Racikan (5*10,000 + 5,000 fee = 55,000) + Embalase (2,000) = 157,000
        // 80% covered = 125,600; patient_payable = 31,400
        $invRes = $this->postJson('/api/invoices/generate', [
            'encounter_id' => $encId,
            'insurer_id' => $insCashlessId,
            'insurance_claim_type' => 'direct_deduct',
            'insurance_policy_no' => 'POL-9988',
        ])->assertCreated();

        $invId = $invRes->json('invoice.id');
        $this->assertSame(157000, $invRes->json('invoice.total_idr'));
        $this->assertSame(125600, $invRes->json('invoice.insurer_covered_idr'));
        $this->assertSame(31400, $invRes->json('invoice.patient_payable_idr'));

        // Partial payment then final payment
        $this->postJson("/api/invoices/{$invId}/pay", ['payment_method' => 'cash', 'paid_idr' => 20000])
            ->assertOk()->assertJsonPath('invoice.status', 'partial');

        $this->postJson("/api/invoices/{$invId}/pay", ['payment_method' => 'qris', 'paid_idr' => 11400])
            ->assertOk()->assertJsonPath('invoice.status', 'paid');

        $this->postJson("/api/invoices/{$invId}/settle-claim")
            ->assertOk()->assertJsonPath('invoice.insurance_claim_status', 'settled');

        // Also test reimburse mode on a second encounter
        $this->actingAs($admin);
        $enc2Id = $this->postJson('/api/encounters', [
            'patient_id' => $patient->id,
            'unit_id' => $unitPoli->id,
        ])->assertCreated()->json('encounter.id');

        $this->actingAs($kasir);
        $insReimb = Insurer::create([
            'code' => 'REIMB-1', 'name' => 'Corporate Reimburse', 'insurer_type' => 'corporate',
            'default_claim_type' => 'reimburse', 'coverage_mode' => 'full', 'coverage_value' => 100,
        ]);

        $this->postJson('/api/invoices/generate', [
            'encounter_id' => $enc2Id,
            'consultation_fee_idr' => 100000,
            'insurer_id' => $insReimb->id,
            'insurance_claim_type' => 'reimburse',
        ])->assertCreated()
            ->assertJsonPath('invoice.insurer_covered_idr', 0)
            ->assertJsonPath('invoice.patient_payable_idr', 100000)
            ->assertJsonPath('invoice.insurance_claim_status', 'pending_claim');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function makeTestEs256Keys(): array
    {
        $cfg = tempnam(sys_get_temp_dir(), 'test_ocnf_');
        file_put_contents($cfg, "[req]\ndistinguished_name=dn\n[dn]\n");
        $res = openssl_pkey_new(['config' => $cfg, 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($res, $privPem, null, ['config' => $cfg]);
        @unlink($cfg);
        $details = openssl_pkey_get_details($res);

        return [$details['key'], $privPem];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function signToken(array $claims, string $privPem, string $kid): string
    {
        $b64 = fn (string $raw) => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $header = $b64(json_encode(['alg' => 'ES256', 'typ' => 'SIMRS-LIC', 'kid' => $kid], JSON_THROW_ON_ERROR));
        $payload = $b64(json_encode($claims, JSON_THROW_ON_ERROR));
        openssl_sign("{$header}.{$payload}", $sig, $privPem, OPENSSL_ALGO_SHA256);

        return "{$header}.{$payload}." . $b64($sig);
    }

    public function test_staff_can_login_with_email_or_username(): void
    {
        $user = User::factory()->create([
            'username' => 'superadmin',
            'email' => 'superadmin@rs.id',
            'password' => 'secret1234',
            'role' => HospitalRbac::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        // Login with username
        $this->postJson('/api/login', [
            'identity' => 'superadmin',
            'password' => 'secret1234',
        ])->assertOk()->assertJsonPath('user.id', $user->id);

        $this->postJson('/api/logout')->assertOk();

        // Login with email via identity
        $this->postJson('/api/login', [
            'identity' => 'superadmin@rs.id',
            'password' => 'secret1234',
        ])->assertOk()->assertJsonPath('user.role', HospitalRbac::ROLE_SUPER_ADMIN);
    }

    public function test_dynamic_menus_multi_role_switch_and_superadmin_management_boundary(): void
    {
        app(\Modules\Template\Services\RbacSyncService::class)->ensureDefaultsSeeded();

        $superadmin = User::factory()->create([
            'username' => 'dev.root',
            'email' => 'dev.root@rs.id',
            'role' => HospitalRbac::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);
        $adminRs = User::factory()->create([
            'username' => 'admin.poli',
            'email' => 'admin.poli@rs.id',
            'role' => HospitalRbac::ROLE_ADMIN_RS,
            'is_active' => true,
        ]);
        $multiUser = User::factory()->create([
            'username' => 'dr.budi',
            'email' => 'dr.budi@rs.id',
            'role' => HospitalRbac::ROLE_DOKTER,
            'is_active' => true,
        ]);

        $dokterRole = \Modules\Template\Models\Role::where('slug', HospitalRbac::ROLE_DOKTER)->firstOrFail();
        $kasirRole = \Modules\Template\Models\Role::where('slug', HospitalRbac::ROLE_KASIR)->firstOrFail();
        $superRole = \Modules\Template\Models\Role::where('slug', HospitalRbac::ROLE_SUPER_ADMIN)->firstOrFail();

        // Admin RS cannot access developer menu/role management
        $this->actingAs($adminRs);
        $this->getJson('/api/management/menus')->assertForbidden();

        // Superadmin can create a parent folder & child menu, and assign to role
        $this->actingAs($superadmin);
        $folderId = $this->postJson('/api/management/menus', [
            'label' => 'Folder Operasional',
            'icon' => 'Folder',
            'tone' => 'blue',
            'to' => '#operasional',
            'order_num' => 5,
            'role_ids' => [$dokterRole->id],
        ])->assertCreated()->json('menu.id');

        $childId = $this->postJson('/api/management/menus', [
            'label' => 'Sub Antrian',
            'to' => '/antrian',
            'parent_id' => $folderId,
            'component_key' => 'antrian',
            'order_num' => 6,
            'role_ids' => [$dokterRole->id],
        ])->assertCreated()->json('menu.id');

        // Anti-cycle protection: cannot set folder's parent to its own child
        $this->patchJson("/api/management/menus/{$folderId}", [
            'parent_id' => $childId,
        ])->assertStatus(422)->assertJsonValidationErrors('parent_id');

        // Assign multi-role (dokter + kasir) to multiUser
        $this->postJson("/api/management/users/{$multiUser->id}/roles", [
            'role_ids' => [$dokterRole->id, $kasirRole->id],
            'primary_role_id' => $dokterRole->id,
        ])->assertOk();

        // Multi-role user starts as dokter (can rajal.soap, cannot billing.manage)
        $this->actingAs($multiUser);
        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.role', HospitalRbac::ROLE_DOKTER)
            ->assertJsonCount(2, 'user.assigned_roles');
        $this->getJson('/api/invoices')->assertForbidden();

        // Cannot switch to unassigned superadmin role
        $this->postJson('/api/switch-role', ['role_id' => $superRole->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('role_id');

        // Switch to kasir: now billing works and menus reflect kasir
        $this->postJson('/api/switch-role', ['role_id' => $kasirRole->id])
            ->assertOk()
            ->assertJsonPath('user.role', HospitalRbac::ROLE_KASIR);
        $this->getJson('/api/invoices')->assertOk();
    }

    public function test_future_date_reservation_schedule_lookup_and_day_validation(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(9));

        $admin = User::factory()->create(['role' => HospitalRbac::ROLE_ADMIN_RS]);
        $unit = Unit::create(['code' => 'INT', 'name' => 'Poli Penyakit Dalam', 'unit_type' => 'poli', 'queue_prefix' => 'B', 'floor_label' => 'Lt 2']);
        $room = Room::create(['code' => 'R2', 'name' => 'Ruang Dalam 1', 'floor_label' => 'Lt 2', 'room_type' => 'consultation']);
        $doctor = StaffProfile::create(['unit_id' => $unit->id, 'employee_code' => 'DR-INT', 'name' => 'dr. Maya Sp.PD', 'profession' => 'dokter']);
        $patient = Patient::create(['mrn' => 'RM-000201', 'name' => 'Budi Santoso', 'address' => 'Jl. Anggrek No. 12', 'gender' => 'L']);

        $tomorrow = now()->addDay();
        $dayAfter = now()->addDays(2);

        $this->actingAs($admin);
        $scheduleId = $this->postJson('/api/hris/schedules', [
            'staff_id' => $doctor->id,
            'unit_id' => $unit->id,
            'room_id' => $room->id,
            'day_of_week' => $tomorrow->isoWeekday(),
            'start_time' => '08:00',
            'end_time' => '12:00',
            'reservation_quota' => 5,
            'walkin_quota' => 5,
        ])->assertCreated()->json('schedule.id');

        // Fetching practicing doctors for tomorrow + all_days returns both tomorrow's practicing schedule and all_schedules
        $this->getJson('/api/hris/practicing-doctors?date=' . $tomorrow->toDateString() . '&all_days=1')
            ->assertOk()
            ->assertJsonCount(1, 'practicing_doctors')
            ->assertJsonPath('practicing_doctors.0.id', $scheduleId)
            ->assertJsonCount(1, 'all_schedules');

        // Booking on wrong day returns clear day-mismatch error
        $this->postJson('/api/reservations', [
            'patient_id' => $patient->id,
            'doctor_schedule_id' => $scheduleId,
            'reservation_date' => $dayAfter->toDateString(),
            'slot_time' => '09:00',
        ])->assertStatus(422)->assertJsonValidationErrors('reservation_date');

        // Booking on matching future practice date succeeds and appears in /api/reservations
        $this->postJson('/api/reservations', [
            'patient_id' => $patient->id,
            'doctor_schedule_id' => $scheduleId,
            'reservation_date' => $tomorrow->toDateString(),
            'slot_time' => '08:00',
        ])->assertCreated();

        $this->getJson('/api/reservations')
            ->assertOk()
            ->assertJsonCount(1, 'reservations');
    }

    public function test_patient_multi_token_search_by_mrn_name_address_nik_and_combination(): void
    {
        $admin = User::factory()->create(['role' => HospitalRbac::ROLE_ADMIN_RS]);
        Patient::create([
            'mrn' => 'RM-000301',
            'nik' => '3174011122334455',
            'name' => 'Siti Rahma',
            'address' => 'Jl. Melati No. 8 Bandung',
            'gender' => 'P',
        ]);
        Patient::create([
            'mrn' => 'RM-000302',
            'nik' => '3174099988776655',
            'name' => 'Budi Santoso',
            'address' => 'Jl. Mawar No. 3 Jakarta',
            'gender' => 'L',
        ]);

        $this->actingAs($admin);

        // Search by No. RM
        $this->getJson('/api/patients?q=RM-000301')->assertOk()->assertJsonCount(1, 'patients')->assertJsonPath('patients.0.name', 'Siti Rahma');
        // Search by Nama
        $this->getJson('/api/patients?q=Budi')->assertOk()->assertJsonCount(1, 'patients')->assertJsonPath('patients.0.mrn', 'RM-000302');
        // Search by Alamat
        $this->getJson('/api/patients?q=Melati')->assertOk()->assertJsonCount(1, 'patients')->assertJsonPath('patients.0.mrn', 'RM-000301');
        // Search by No. KTP (NIK)
        $this->getJson('/api/patients?q=3174011122334455')->assertOk()->assertJsonCount(1, 'patients')->assertJsonPath('patients.0.mrn', 'RM-000301');
        // Search by kombinasi Alamat + Nama (urutan terbalik)
        $this->getJson('/api/patients?q=' . urlencode('Melati Siti'))->assertOk()->assertJsonCount(1, 'patients')->assertJsonPath('patients.0.mrn', 'RM-000301');
        // Non-matching combination returns 0
        $this->getJson('/api/patients?q=' . urlencode('Melati Budi'))->assertOk()->assertJsonCount(0, 'patients');

        // Scoped identity + address disambiguation ("Slamet" at "Jl. Slamet" vs "Jl. Selamet" vs "Budi" at "Jl. Slamet")
        Patient::create(['mrn' => 'RM-000303', 'name' => 'Slamet Riyadi', 'address' => 'Jl. Mawar No. 5', 'birth_date' => '1981-03-10', 'phone' => '081211110010', 'gender' => 'L']);
        Patient::create(['mrn' => 'RM-000304', 'name' => 'Slamet Widodo', 'address' => 'Jl. Selamet No. 12', 'birth_date' => '1968-04-10', 'phone' => '081299990018', 'gender' => 'L']);
        Patient::create(['mrn' => 'RM-000304B', 'name' => 'Slamet Kurniawan', 'address' => 'Jl. Selamet No. 12', 'birth_date' => '2002-09-01', 'phone' => '085788880025', 'gender' => 'L']);
        Patient::create(['mrn' => 'RM-000305', 'name' => 'Budi Pramono', 'address' => 'Jl. Slamet No. 7', 'gender' => 'L']);

        $this->getJson('/api/patients?q=Slamet&address=Selamet')
            ->assertOk()
            ->assertJsonCount(2, 'patients');

        // Additional stacked filter by birth_date or phone narrows down among duplicate Slamet at Jl. Selamet
        $this->getJson('/api/patients?q=Slamet&address=Selamet&birth_date=1968')
            ->assertOk()
            ->assertJsonCount(1, 'patients')
            ->assertJsonPath('patients.0.mrn', 'RM-000304');

        $this->getJson('/api/patients?q=Slamet&address=Selamet&phone=0857')
            ->assertOk()
            ->assertJsonCount(1, 'patients')
            ->assertJsonPath('patients.0.mrn', 'RM-000304B');

        // Even when exact spelling overlaps ("Slamet" + "Slamet"), Budi at Jl. Slamet does NOT match identity "Slamet"
        $this->getJson('/api/patients?q=Slamet&address=Slamet')
            ->assertOk()
            ->assertJsonCount(0, 'patients');
    }
}
