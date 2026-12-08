<?php

namespace Modules\His\Services;

use Modules\License\Services\LicenseService;
use Modules\Queue\Services\ScheduleQuotaService;

use Modules\Hris\Models\DoctorSchedule;
use Modules\His\Models\Encounter;
use Modules\His\Models\EncounterService;
use Modules\Billing\Models\Insurer;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\InvoiceItem;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemBatch;
use Modules\Pharmacy\Models\Prescription;
use Modules\Queue\Models\Queue;
use Modules\Queue\Models\QueueChannel;
use Modules\Queue\Models\Reservation;
use Modules\Inventory\Models\StockMovement;
use Modules\Hris\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClinicalWorkflowService
{
    public function __construct(
        private readonly LicenseService $license,
        private readonly ClinicalAuditService $audit,
        private readonly ScheduleQuotaService $quota,
    ) {}

    public function takeQueue(
        Unit $unit,
        ?int $patientId = null,
        ?QueueChannel $channel = null,
        ?int $doctorScheduleId = null,
        string $source = 'loket',
    ): Queue {
        return DB::transaction(function () use ($unit, $patientId, $channel, $doctorScheduleId, $source): Queue {
            $today = now()->toDateString();
            $doctorId = null;
            $roomId = null;

            if ($doctorScheduleId !== null) {
                /** @var DoctorSchedule $schedule */
                $schedule = DoctorSchedule::with(['staff', 'room'])->lockForUpdate()->findOrFail($doctorScheduleId);

                if (! $schedule->is_active || ! $schedule->staff->is_active) {
                    throw ValidationException::withMessages(['doctor_schedule_id' => ['Jadwal dokter sedang tidak aktif.']]);
                }

                if ($schedule->staff->sip_status === 'expired') {
                    throw ValidationException::withMessages(['doctor_schedule_id' => ['SIP dokter kedaluwarsa.']]);
                }

                $availability = $this->quota->computeAvailability($schedule, $today);
                if ($availability['doctor_unavailable']) {
                    throw ValidationException::withMessages(['doctor_schedule_id' => ['Dokter sedang izin/sakit hari ini.']]);
                }

                if ($availability['available_walkin_slots'] <= 0) {
                    throw ValidationException::withMessages(['doctor_schedule_id' => ['Kuota antrean dokter untuk sesi ini sudah habis.']]);
                }

                $doctorId = $schedule->staff_id;
                $roomId = $schedule->room_id;
            }

            return $this->allocateQueueRecord($today, $unit, $channel, $patientId, $doctorScheduleId, $doctorId, $roomId, $source);
        });
    }

    public function takeConsultationQueueForReservation(Reservation $reservation, ?QueueChannel $channel = null): Queue
    {
        return DB::transaction(function () use ($reservation, $channel): Queue {
            $unit = Unit::findOrFail($reservation->unit_id);

            return $this->allocateQueueRecord(
                $reservation->reservation_date->toDateString(),
                $unit,
                $channel,
                $reservation->patient_id,
                $reservation->doctor_schedule_id,
                $reservation->doctor_id,
                $reservation->room_id,
                'reservation',
            );
        });
    }

    public function dispensePrescription(Prescription $prescription, User $actor, ?\Illuminate\Http\Request $request = null): Prescription
    {
        $setting = $this->license->currentSetting();

        return DB::transaction(function () use ($prescription, $actor, $request, $setting): Prescription {
            /** @var Prescription $locked */
            $locked = Prescription::with(['items.ingredients'])->lockForUpdate()->findOrFail($prescription->id);

            if ($locked->status === 'dispensed') {
                throw ValidationException::withMessages(['status' => ['Resep sudah diserahkan sebelumnya.']]);
            }

            if ($locked->status === 'cancelled') {
                throw ValidationException::withMessages(['status' => ['Resep yang dibatalkan tidak dapat diserahkan.']]);
            }

            if ($setting->require_pharmacy_verification && $locked->verified_at === null) {
                throw ValidationException::withMessages([
                    'verification' => ['Kebijakan RS mewajibkan Telaah Resep (7 Benar) oleh apoteker sebelum penyerahan obat.'],
                ]);
            }

            $strategy = $setting->stock_allocation_strategy ?: 'fefo';

            foreach ($locked->items as $line) {
                if ($line->is_compound) {
                    foreach ($line->ingredients as $ing) {
                        $this->deductItemStockWithStrategy(
                            $ing->item_id,
                            $ing->qty,
                            $strategy,
                            "Penyerahan racikan {$line->compound_name} ({$locked->prescription_no})",
                            $locked->id,
                            $actor,
                        );
                    }
                } elseif ($line->item_id) {
                    $this->deductItemStockWithStrategy(
                        $line->item_id,
                        $line->qty,
                        $strategy,
                        "Penyerahan resep {$locked->prescription_no}",
                        $locked->id,
                        $actor,
                    );
                }
            }

            $locked->update([
                'status' => 'dispensed',
                'dispensed_by' => $actor->id,
                'dispensed_at' => now(),
            ]);

            $this->audit->record(
                $actor,
                'pharmacy.dispensed',
                'Prescription',
                $locked->id,
                "Menyerahkan resep {$locked->prescription_no} (strategi {$strategy})",
                ['encounter_id' => $locked->encounter_id, 'strategy' => $strategy],
                $request,
            );

            return $locked->fresh(['items.item', 'items.ingredients.item', 'encounter.patient', 'verifier']);
        });
    }

    public function receiveBatch(
        Item $item,
        string $batchNo,
        string $expiredAt,
        int $qty,
        int $buyPriceIdr,
        User $actor,
        ?\Illuminate\Http\Request $request = null,
    ): ItemBatch {
        return DB::transaction(function () use ($item, $batchNo, $expiredAt, $qty, $buyPriceIdr, $actor, $request): ItemBatch {
            /** @var Item $lockedItem */
            $lockedItem = Item::lockForUpdate()->findOrFail($item->id);
            $before = $lockedItem->stock_qty;

            $batch = ItemBatch::where('item_id', $lockedItem->id)
                ->where('batch_no', strtoupper(trim($batchNo)))
                ->lockForUpdate()
                ->first();

            if ($batch) {
                $batch->update([
                    'expired_at' => $expiredAt,
                    'qty_received' => $batch->qty_received + $qty,
                    'qty_remaining' => $batch->qty_remaining + $qty,
                    'buy_price_idr' => $buyPriceIdr,
                ]);
            } else {
                $batch = ItemBatch::create([
                    'item_id' => $lockedItem->id,
                    'batch_no' => strtoupper(trim($batchNo)),
                    'expired_at' => $expiredAt,
                    'qty_received' => $qty,
                    'qty_remaining' => $qty,
                    'buy_price_idr' => $buyPriceIdr,
                    'received_at' => now(),
                ]);
            }

            $after = $before + $qty;
            $lockedItem->update(['stock_qty' => $after]);

            StockMovement::create([
                'item_id' => $lockedItem->id,
                'item_batch_id' => $batch->id,
                'movement_type' => 'in',
                'qty_delta' => $qty,
                'stock_before' => $before,
                'stock_after' => $after,
                'reference_type' => 'BatchReceive',
                'reference_id' => $batch->id,
                'note' => "Penerimaan batch {$batch->batch_no} (ED: {$expiredAt})",
                'actor_id' => $actor->id,
                'created_at' => now(),
            ]);

            $this->audit->record($actor, 'inventory.batch_received', 'ItemBatch', $batch->id, "Terima batch {$batch->batch_no} {$lockedItem->name} (+{$qty})", null, $request);

            return $batch->fresh();
        });
    }

    public function adjustStock(Item $item, int $qtyDelta, string $note, User $actor, ?\Illuminate\Http\Request $request = null): Item
    {
        return DB::transaction(function () use ($item, $qtyDelta, $note, $actor, $request): Item {
            /** @var Item $locked */
            $locked = Item::lockForUpdate()->findOrFail($item->id);
            $before = $locked->stock_qty;
            $after = $before + $qtyDelta;

            if ($after < 0) {
                throw ValidationException::withMessages(['qty_delta' => ['Stok tidak boleh menjadi negatif.']]);
            }

            $locked->update(['stock_qty' => $after]);

            StockMovement::create([
                'item_id' => $locked->id,
                'movement_type' => $qtyDelta >= 0 ? 'in' : 'adjustment',
                'qty_delta' => $qtyDelta,
                'stock_before' => $before,
                'stock_after' => $after,
                'reference_type' => 'Manual',
                'reference_id' => null,
                'note' => $note,
                'actor_id' => $actor->id,
                'created_at' => now(),
            ]);

            $this->audit->record($actor, 'inventory.adjusted', 'Item', $locked->id, "Mutasi stok {$locked->name} ({$before} -> {$after})", null, $request);

            return $locked->fresh('batches');
        });
    }

    public function createOrUpdateInvoiceForEncounter(
        Encounter $encounter,
        int $consultationFeeIdr = 0,
        int $discountIdr = 0,
        ?int $insurerId = null,
        string $claimType = 'none',
        ?string $policyNo = null,
    ): Invoice {
        return DB::transaction(function () use ($encounter, $consultationFeeIdr, $discountIdr, $insurerId, $claimType, $policyNo): Invoice {
            $existing = Invoice::where('encounter_id', $encounter->id)->lockForUpdate()->first();
            if ($existing && $existing->status === 'paid') {
                return $existing->load(['items', 'patient', 'insurer', 'payments', 'encounter']);
            }

            $invoice = $existing ?? Invoice::create([
                'invoice_no' => 'INV-' . now()->format('Ymd') . '-' . \Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(5)),
                'encounter_id' => $encounter->id,
                'patient_id' => $encounter->patient_id,
                'status' => 'unpaid',
            ]);

            $invoice->items()->delete();

            $subtotal = 0;

            $orderedServices = EncounterService::with('service')
                ->where('encounter_id', $encounter->id)
                ->where('status', '!=', 'cancelled')
                ->get();

            foreach ($orderedServices as $svc) {
                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'item_type' => $svc->service->category,
                    'description' => $svc->service->name,
                    'qty' => $svc->qty,
                    'unit_price_idr' => $svc->unit_price_idr,
                    'line_total_idr' => $svc->line_total_idr,
                ]);
                $subtotal += $svc->line_total_idr;
            }

            if ($consultationFeeIdr > 0 && ! $orderedServices->contains(fn ($s) => $s->service->category === 'consultation')) {
                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'item_type' => 'consultation',
                    'description' => "Konsultasi & Pemeriksaan ({$encounter->unit->name})",
                    'qty' => 1,
                    'unit_price_idr' => $consultationFeeIdr,
                    'line_total_idr' => $consultationFeeIdr,
                ]);
                $subtotal += $consultationFeeIdr;
            }

            $dispensedPrescriptions = Prescription::with(['items.item', 'items.ingredients.item'])
                ->where('encounter_id', $encounter->id)
                ->where('status', 'dispensed')
                ->get();

            foreach ($dispensedPrescriptions as $rx) {
                foreach ($rx->items as $line) {
                    if ($line->is_compound) {
                        $ingredientsCost = $line->ingredients->sum(fn ($ing) => $ing->qty * $ing->unit_price_idr);
                        $lineTotal = $ingredientsCost + $line->compound_fee_idr;
                        InvoiceItem::create([
                            'invoice_id' => $invoice->id,
                            'item_type' => 'medicine',
                            'description' => "Racikan: {$line->compound_name} ({$rx->prescription_no})",
                            'qty' => 1,
                            'unit_price_idr' => $lineTotal,
                            'line_total_idr' => $lineTotal,
                        ]);
                        $subtotal += $lineTotal;
                    } else {
                        $lineTotal = $line->qty * $line->unit_price_idr;
                        InvoiceItem::create([
                            'invoice_id' => $invoice->id,
                            'item_type' => 'medicine',
                            'description' => "{$line->item?->name} ({$rx->prescription_no})",
                            'qty' => $line->qty,
                            'unit_price_idr' => $line->unit_price_idr,
                            'line_total_idr' => $lineTotal,
                        ]);
                        $subtotal += $lineTotal;
                    }
                }

                if ($rx->embalase_fee_idr > 0) {
                    InvoiceItem::create([
                        'invoice_id' => $invoice->id,
                        'item_type' => 'procedure',
                        'description' => "Jasa Embalase Farmasi ({$rx->prescription_no})",
                        'qty' => 1,
                        'unit_price_idr' => $rx->embalase_fee_idr,
                        'line_total_idr' => $rx->embalase_fee_idr,
                    ]);
                    $subtotal += $rx->embalase_fee_idr;
                }
            }

            $safeDiscount = min($subtotal, max(0, $discountIdr));
            $totalIdr = $subtotal - $safeDiscount;

            $insurerCovered = 0;
            $claimStatus = 'none';
            $resolvedClaimType = 'none';
            $resolvedInsurerId = null;

            if ($insurerId && $claimType !== 'none') {
                $insurer = Insurer::findOrFail($insurerId);
                $resolvedInsurerId = $insurer->id;
                $resolvedClaimType = $claimType;
                $claimStatus = 'pending_claim';

                if ($claimType === 'direct_deduct') {
                    $insurerCovered = match ($insurer->coverage_mode) {
                        'full' => $totalIdr,
                        'percentage' => (int) floor($totalIdr * min(100, $insurer->coverage_value) / 100),
                        'fixed_cap' => min($totalIdr, (int) $insurer->coverage_value),
                        default => 0,
                    };
                }
            }

            $patientPayable = max(0, $totalIdr - $insurerCovered);
            $nextStatus = $patientPayable === 0 && $totalIdr > 0 ? 'paid' : ($invoice->paid_idr > 0 ? 'partial' : 'unpaid');

            $invoice->update([
                'insurer_id' => $resolvedInsurerId,
                'insurance_claim_type' => $resolvedClaimType,
                'insurance_policy_no' => $policyNo,
                'subtotal_idr' => $subtotal,
                'discount_idr' => $safeDiscount,
                'total_idr' => $totalIdr,
                'insurer_covered_idr' => $insurerCovered,
                'patient_payable_idr' => $patientPayable,
                'status' => $nextStatus,
                'insurance_claim_status' => $claimStatus,
                'paid_at' => $nextStatus === 'paid' && ! $invoice->paid_at ? now() : $invoice->paid_at,
            ]);

            if ($nextStatus === 'paid') {
                $encounter->update(['status' => 'billed']);
            }

            return $invoice->fresh(['items', 'patient', 'insurer', 'payments', 'encounter']);
        });
    }

    private function deductItemStockWithStrategy(
        int $itemId,
        int $neededQty,
        string $strategy,
        string $note,
        int $prescriptionId,
        User $actor,
    ): void {
        /** @var Item $item */
        $item = Item::lockForUpdate()->findOrFail($itemId);
        $hasBatches = ItemBatch::where('item_id', $item->id)->exists();

        if (! $hasBatches) {
            if ($item->stock_qty < $neededQty) {
                throw ValidationException::withMessages([
                    'stock' => ["Stok {$item->name} tidak mencukupi (tersedia {$item->stock_qty}, dibutuhkan {$neededQty})."],
                ]);
            }

            $before = $item->stock_qty;
            $after = $before - $neededQty;
            $item->update(['stock_qty' => $after]);

            StockMovement::create([
                'item_id' => $item->id,
                'movement_type' => 'out',
                'qty_delta' => -$neededQty,
                'stock_before' => $before,
                'stock_after' => $after,
                'reference_type' => 'Prescription',
                'reference_id' => $prescriptionId,
                'note' => $note,
                'actor_id' => $actor->id,
                'created_at' => now(),
            ]);

            return;
        }

        $today = now()->toDateString();
        $batchQuery = ItemBatch::where('item_id', $item->id)
            ->where('qty_remaining', '>', 0)
            ->whereDate('expired_at', '>=', $today)
            ->lockForUpdate();

        if ($strategy === 'fifo') {
            $batchQuery->orderBy('id');
        } else {
            $batchQuery->orderBy('expired_at')->orderBy('id');
        }

        $batches = $batchQuery->get();
        $totalValidStock = (int) $batches->sum('qty_remaining');

        if ($totalValidStock < $neededQty) {
            throw ValidationException::withMessages([
                'stock' => ["Stok non-kedaluwarsa {$item->name} tidak mencukupi (tersedia {$totalValidStock}, dibutuhkan {$neededQty})."],
            ]);
        }

        $remainingToDeduct = $neededQty;
        $runningStock = $item->stock_qty;

        foreach ($batches as $batch) {
            if ($remainingToDeduct <= 0) {
                break;
            }

            $take = min($remainingToDeduct, $batch->qty_remaining);
            $batch->update(['qty_remaining' => $batch->qty_remaining - $take]);

            $before = $runningStock;
            $runningStock = max(0, $before - $take);

            StockMovement::create([
                'item_id' => $item->id,
                'item_batch_id' => $batch->id,
                'movement_type' => 'out',
                'qty_delta' => -$take,
                'stock_before' => $before,
                'stock_after' => $runningStock,
                'reference_type' => 'Prescription',
                'reference_id' => $prescriptionId,
                'note' => "{$note} [Batch {$batch->batch_no}, ED {$batch->expired_at->toDateString()}]",
                'actor_id' => $actor->id,
                'created_at' => now(),
            ]);

            $remainingToDeduct -= $take;
        }

        $item->update(['stock_qty' => $runningStock]);
    }

    private function allocateQueueRecord(
        string $date,
        Unit $unit,
        ?QueueChannel $channel,
        ?int $patientId,
        ?int $doctorScheduleId,
        ?int $doctorId,
        ?int $roomId,
        string $source,
    ): Queue {
        $seqQuery = Queue::whereDate('queue_date', $date)->lockForUpdate();
        if ($channel) {
            $seqQuery->where('queue_channel_id', $channel->id);
        } else {
            $seqQuery->where('unit_id', $unit->id);
        }

        $nextSeq = ((int) $seqQuery->max('sequence_no')) + 1;
        $prefix = $channel ? $channel->prefix : $unit->queue_prefix;
        $queueNumber = $prefix . '-' . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);

        return Queue::create([
            'queue_date' => $date,
            'unit_id' => $unit->id,
            'queue_channel_id' => $channel?->id,
            'patient_id' => $patientId,
            'doctor_schedule_id' => $doctorScheduleId,
            'doctor_id' => $doctorId,
            'room_id' => $roomId,
            'sequence_no' => $nextSeq,
            'queue_number' => $queueNumber,
            'status' => 'waiting',
            'source' => $source,
        ])->load(['unit', 'channel', 'patient', 'doctor', 'room']);
    }
}
