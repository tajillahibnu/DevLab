<script setup lang="ts">
import { formatIdr, type PrintDocType } from '@/lib/api';

const props = defineProps<{
  documentType: PrintDocType;
  facility?: { name?: string; npsn?: string; installation_uid?: string };
  doc: any;
}>();

const emit = defineEmits<{ (e: 'close'): void }>();

function triggerOsPrint() {
  window.print();
}
</script>

<template>
  <div class="modal-backdrop">
    <div class="modal-card print-modal-wide">
      <div class="modal-head no-print">
        <h3>Pratinjau Cetak Terotorisasi — {{ doc.title }}</h3>
        <div class="row-actions">
          <button type="button" class="btn-primary" @click="triggerOsPrint">Cetak Sekarang</button>
          <button type="button" class="btn-small" @click="emit('close')">Tutup</button>
        </div>
      </div>

      <div class="print-sheet">
        <div v-if="props.documentType === 'queue_ticket'" class="slip-ticket">
          <div class="slip-header">
            <strong>{{ facility?.name || 'Sekolah Lokal' }}</strong>
            <small v-if="facility?.npsn">NPSN: {{ facility.npsn }}</small>
          </div>
          <div class="slip-divider"></div>
          <div class="slip-meta">
            <span>{{ doc.unit }}</span>
            <small>{{ doc.purpose }}</small>
          </div>
          <div class="slip-big-number">{{ doc.queue_number }}</div>
          <div class="slip-meta">
            <strong>{{ doc.visitor_name }}</strong>
            <small>{{ doc.date }}</small>
          </div>
        </div>

        <div v-else-if="props.documentType === 'student_rapor'" class="receipt-sheet">
          <div class="receipt-top">
            <div>
              <strong>{{ facility?.name || 'Sekolah Lokal' }}</strong>
              <div class="sub">NPSN: {{ facility?.npsn || '-' }}</div>
              <h4 style="margin-top:8px">{{ doc.title }}</h4>
            </div>
            <div style="text-align:right">
              <div class="sub mono">NISN: {{ doc.nisn }}</div>
              <div class="sub">Tingkat: {{ doc.grade_level }}</div>
            </div>
          </div>
          <div class="receipt-info">
            <div>Nama Siswa: <strong>{{ doc.student_name }}</strong> (NIS: {{ doc.nis || '-' }})</div>
          </div>
          <table class="tbl" style="margin-top:12px">
            <thead>
              <tr><th>Mata Pelajaran</th><th>Jenis</th><th>Nilai</th><th>Predikat</th><th>Catatan Guru</th></tr>
            </thead>
            <tbody>
              <tr v-for="(g, i) in doc.grades || []" :key="i">
                <td>{{ g.subject }}</td>
                <td>{{ String(g.type || '').toUpperCase() }}</td>
                <td class="mono">{{ g.score }}</td>
                <td><strong>{{ g.predicate }}</strong></td>
                <td>{{ g.note || '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-else-if="props.documentType === 'spp_receipt'" class="receipt-sheet">
          <div class="receipt-top">
            <div>
              <strong>{{ facility?.name || 'Sekolah Lokal' }}</strong>
              <h4 style="margin-top:8px">{{ doc.title }}</h4>
            </div>
            <div style="text-align:right">
              <div class="badge ok">{{ String(doc.status || '').toUpperCase() }}</div>
              <div class="sub mono">{{ doc.invoice_number }}</div>
            </div>
          </div>
          <div class="receipt-info">
            <div>Siswa: <strong>{{ doc.student_name }}</strong> (NISN: {{ doc.nisn }})</div>
            <div>Periode: <strong>{{ doc.billing_period }}</strong> · Sumber Dana: <strong>{{ doc.funding_source }}</strong></div>
            <div>Total Tagihan Siswa: <strong>{{ formatIdr(doc.total_idr || 0) }}</strong> · Terbayar: <strong>{{ formatIdr(doc.paid_amount_idr || 0) }}</strong></div>
          </div>
        </div>

        <div v-else class="receipt-sheet">
          <h4>{{ doc.title }}</h4>
          <pre class="mono" style="white-space:pre-wrap;font-size:12px">{{ JSON.stringify(doc, null, 2) }}</pre>
        </div>
      </div>
    </div>
  </div>
</template>
