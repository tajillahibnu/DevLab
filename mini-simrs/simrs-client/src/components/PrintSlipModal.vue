<script setup lang="ts">
import { formatIdr } from '../lib/api';

const props = defineProps<{
  documentType: 'queue_ticket' | 'soap_resume' | 'pharmacy_label' | 'billing_receipt';
  doc: any;
}>();

const emit = defineEmits<{ (e: 'close'): void }>();

function triggerOsPrint() {
  window.print();
}

function claimTypeLabel(type: string | undefined): string {
  if (type === 'direct_deduct') return 'Asuransi Potong Langsung (Cashless)';
  if (type === 'reimburse') return 'Asuransi Reimburse (Kwitansi Klaim)';
  return 'Umum / Pribadi';
}
</script>

<template>
  <div class="modal-backdrop" @click.self="emit('close')">
    <div class="modal-card print-modal-wide">
      <div class="modal-head no-print">
        <h3>Pratinjau Cetak Terotorisasi — {{ doc.title }}</h3>
        <div class="row-actions">
          <button type="button" class="btn-primary" @click="triggerOsPrint">Cetak Sekarang</button>
          <button type="button" class="btn-small" @click="emit('close')">Tutup</button>
        </div>
      </div>

      <div id="simrs-print-sheet" class="print-sheet">
        <!-- 1. TIKET ANTREAN -->
        <div v-if="props.documentType === 'queue_ticket'" class="slip-ticket">
          <div class="slip-header">
            <strong>{{ doc.facility?.name }}</strong>
            <small v-if="doc.facility?.address">{{ doc.facility.address }}</small>
          </div>
          <div class="slip-divider"></div>
          <div class="slip-meta">
            <span>{{ doc.unit_name }}</span>
            <small>{{ doc.floor_label }}</small>
          </div>
          <div class="slip-big-number">{{ doc.queue_number }}</div>
          <div class="slip-meta" v-if="doc.patient_name">
            <strong>{{ doc.patient_name }}</strong>
            <small>No. RM: {{ doc.mrn }}</small>
          </div>
          <div class="slip-qr-box">{{ doc.qr_value }}</div>
          <div class="slip-footer">
            <div>{{ doc.date }} · {{ doc.taken_at }}</div>
            <small>{{ doc.facility?.footer }}</small>
          </div>
        </div>

        <!-- 2. ETIKET OBAT FARMASI (STANDAR & RACIKAN) -->
        <div v-else-if="props.documentType === 'pharmacy_label'" class="etiket-grid">
          <div v-for="item in doc.items" :key="item.id" class="etiket-card">
            <div class="etiket-head">
              <strong>INSTALASI FARMASI · {{ doc.facility?.name }}</strong>
              <small>Resep: {{ doc.prescription_no }}</small>
            </div>
            <div class="etiket-patient">
              <strong>{{ doc.patient_name }}</strong>
              <small>RM: {{ doc.mrn }} · {{ doc.unit_name }}</small>
            </div>
            <div class="etiket-drug">
              <div style="display:flex;justify-content:space-between;gap:6px;align-items:center">
                <strong>{{ item.name }}</strong>
                <span v-if="item.drug_class" class="cred-pill">{{ item.drug_class }}</span>
              </div>
              <small v-if="item.composition">Komposisi: {{ item.composition }}</small>
              <small>Jumlah: {{ item.qty }} {{ item.unit }}</small>
              <div class="etiket-signa">{{ item.instruction }}</div>
            </div>
            <div class="etiket-foot">{{ doc.facility?.footer }}</div>
          </div>
        </div>

        <!-- 3. KWITANSI BILLING + ASURANSI -->
        <div v-else-if="props.documentType === 'billing_receipt'" class="receipt-sheet">
          <div class="receipt-top">
            <div>
              <strong>{{ doc.facility?.name }}</strong>
              <div class="sub">{{ doc.facility?.address }} · {{ doc.facility?.phone }}</div>
              <h4 style="margin-top:8px">{{ doc.title }}</h4>
            </div>
            <div style="text-align:right">
              <div class="badge ok">{{ String(doc.status || '').toUpperCase() }}</div>
              <div class="sub">No: {{ doc.invoice_no }}</div>
              <div class="sub">Kunjungan: {{ doc.encounter_no }}</div>
            </div>
          </div>
          <div class="receipt-info">
            <div>Pasien: <strong>{{ doc.patient?.name }}</strong> (RM: {{ doc.patient?.mrn }})</div>
            <div>Unit / Dokter: <strong>{{ doc.unit }}</strong> — {{ doc.doctor || '-' }}</div>
            <div>Penjamin: <strong>{{ doc.insurer_name || 'Umum / Pribadi' }}</strong> <span v-if="doc.insurance_policy_no">(Polis: {{ doc.insurance_policy_no }})</span></div>
            <div>Skema Klaim: <strong>{{ claimTypeLabel(doc.insurance_claim_type) }}</strong></div>
          </div>
          <table class="tbl">
            <thead>
              <tr><th>Layanan / Item</th><th>Kategori</th><th>Qty</th><th>Harga</th><th>Subtotal</th></tr>
            </thead>
            <tbody>
              <tr v-for="it in doc.items" :key="it.id">
                <td>{{ it.description }}</td>
                <td>{{ it.item_type }}</td>
                <td>{{ it.qty }}</td>
                <td>{{ formatIdr(it.unit_price_idr) }}</td>
                <td><strong>{{ formatIdr(it.line_total_idr) }}</strong></td>
              </tr>
            </tbody>
          </table>
          <div class="receipt-totals">
            <div><span>Subtotal</span><strong>{{ formatIdr(doc.subtotal_idr) }}</strong></div>
            <div><span>Diskon</span><strong>{{ formatIdr(doc.discount_idr) }}</strong></div>
            <div class="grand"><span>Total Tagihan</span><strong>{{ formatIdr(doc.total_idr) }}</strong></div>
            <div v-if="doc.insurer_covered_idr > 0"><span>Ditanggung Asuransi (Potong Langsung)</span><strong>-{{ formatIdr(doc.insurer_covered_idr) }}</strong></div>
            <div><span>Bagian Pasien</span><strong>{{ formatIdr(doc.patient_payable_idr ?? doc.total_idr) }}</strong></div>
            <div><span>Telah Dibayar Pasien</span><strong>{{ formatIdr(doc.paid_idr) }}</strong></div>
            <div><span>Sisa Bagian Pasien</span><strong>{{ formatIdr(doc.remaining_patient_idr ?? 0) }}</strong></div>
          </div>
          <div class="slip-footer">{{ doc.facility?.footer }}</div>
        </div>

        <!-- 4. RESUME MEDIS SOAP -->
        <div v-else class="receipt-sheet">
          <div class="receipt-top">
            <div>
              <strong>{{ doc.facility?.name }}</strong>
              <div class="sub">{{ doc.facility?.address }} · {{ doc.facility?.phone }}</div>
              <h4 style="margin-top:8px">{{ doc.title }}</h4>
            </div>
            <div style="text-align:right">
              <div class="sub">No: {{ doc.encounter_no }}</div>
              <div class="sub">Unit: {{ doc.unit }}</div>
            </div>
          </div>
          <div class="receipt-info">
            <div>Pasien: <strong>{{ doc.patient?.name }}</strong> (RM: {{ doc.patient?.mrn }} · {{ doc.patient?.gender }})</div>
            <div>Dokter: <strong>{{ doc.doctor || '-' }}</strong> <span v-if="doc.doctor_sip">(SIP: {{ doc.doctor_sip }})</span></div>
          </div>
          <div class="soap-resume-grid" v-if="doc.soap">
            <div><small>SUBJECTIVE (S)</small><p>{{ doc.soap.subjective || '-' }}</p></div>
            <div><small>OBJECTIVE (O)</small><p>{{ doc.soap.objective || '-' }}</p></div>
            <div><small>ASSESSMENT (A)</small><p>{{ doc.soap.assessment || '-' }}</p></div>
            <div><small>PLAN (P)</small><p>{{ doc.soap.plan || '-' }}</p></div>
          </div>
          <div class="slip-footer">{{ doc.facility?.footer }}</div>
        </div>
      </div>
    </div>
  </div>
</template>
