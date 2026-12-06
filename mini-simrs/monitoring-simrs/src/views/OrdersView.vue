<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import AppModal from '../components/AppModal.vue';
import { HisSelect, HisTextField } from '../components/his';
import { apiFetch, formatDateTime, formatIdr, hasPermission } from '../lib/api';

const showPkgModal = ref(false);
const showOrderModal = ref(false);

const packages = ref<any[]>([]);
const orders = ref<any[]>([]);
const installations = ref<any[]>([]);
const error = ref('');
const notice = ref('');

const pkgForm = reactive({
  code: '',
  name: '',
  billing_mode: 'monthly' as 'monthly' | 'balance',
  duration_days: 30,
  quota_amount: 500,
  price_idr: 1500000,
  description: '',
});

const orderForm = reactive({
  installation_id: '' as string | number,
  package_id: '' as string | number,
  payment_reference: '',
  payment_notes: '',
});

async function loadAll() {
  error.value = '';
  try {
    const [pkgRes, ordRes, instRes] = await Promise.all([
      apiFetch<{ packages: any[] }>('/api/packages'),
      apiFetch<{ orders: any[] }>('/api/orders'),
      apiFetch<{ installations: any[] }>('/api/installations'),
    ]);
    packages.value = pkgRes.packages;
    orders.value = ordRes.orders;
    installations.value = instRes.installations;
    if (!orderForm.installation_id && installations.value.length) {
      orderForm.installation_id = installations.value[0].id;
    }
    if (!orderForm.package_id && packages.value.length) {
      orderForm.package_id = packages.value[0].id;
    }
  } catch (err: any) {
    error.value = err.message;
  }
}

async function createPackage() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/packages', {
      method: 'POST',
      body: JSON.stringify({
        ...pkgForm,
        duration_days: pkgForm.billing_mode === 'monthly' ? Number(pkgForm.duration_days) : null,
        quota_amount: pkgForm.billing_mode === 'balance' ? Number(pkgForm.quota_amount) : null,
        price_idr: Number(pkgForm.price_idr),
      }),
    });
    pkgForm.code = '';
    pkgForm.name = '';
    pkgForm.description = '';
    showPkgModal.value = false;
    notice.value = 'Paket berhasil dibuat.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function createOrder() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/orders', {
      method: 'POST',
      body: JSON.stringify({
        ...orderForm,
        installation_id: Number(orderForm.installation_id),
        package_id: Number(orderForm.package_id),
      }),
    });
    orderForm.payment_reference = '';
    orderForm.payment_notes = '';
    showOrderModal.value = false;
    notice.value = 'Order berhasil dibuat (menunggu verifikasi pembayaran).';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function verifyOrder(order: any, status: 'verified' | 'rejected') {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch(`/api/orders/${order.id}/verify`, {
      method: 'POST',
      body: JSON.stringify({ payment_status: status }),
    });
    notice.value = `Order ${order.order_number} ditandai sebagai ${status}.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

onMounted(loadAll);
</script>

<template>
  <section class="panel-stack">
    <p v-if="error" class="alert-error">{{ error }}</p>
    <p v-if="notice" class="alert-success">{{ notice }}</p>

    <section class="surface-card">
      <div class="card-head">
        <h3>Master Paket Tersedia ({{ packages.length }})</h3>
        <div class="actions-cell">
          <button v-if="hasPermission('packages.manage')" type="button" class="btn-outline-dark" @click="showPkgModal = true">+ Tambah Paket</button>
          <button v-if="hasPermission('orders.create')" type="button" class="btn-primary" @click="showOrderModal = true">+ Buat Order</button>
        </div>
      </div>
      <table class="data-table">
        <thead>
          <tr><th>Kode</th><th>Nama</th><th>Model</th><th>Kuota / Durasi</th><th>Harga</th></tr>
        </thead>
        <tbody>
          <tr v-for="pkg in packages" :key="pkg.id">
            <td><code>{{ pkg.code }}</code></td>
            <td>{{ pkg.name }}</td>
            <td>{{ pkg.billing_mode === 'balance' ? 'Saldo (Online Only)' : 'Kontrak Masa Berlaku' }}</td>
            <td>{{ pkg.billing_mode === 'balance' ? `${pkg.quota_amount} pasien` : `${pkg.duration_days} hari` }}</td>
            <td>{{ formatIdr(pkg.price_idr) }}</td>
          </tr>
        </tbody>
      </table>
    </section>

    <section class="surface-card">
      <div class="card-head"><h3>Daftar Order & Verifikasi Pembayaran ({{ orders.length }})</h3></div>
      <table class="data-table">
        <thead>
          <tr><th>No. Order</th><th>Instalasi</th><th>Paket</th><th>Nominal</th><th>Status</th><th>Aksi</th></tr>
        </thead>
        <tbody>
          <tr v-for="ord in orders" :key="ord.id">
            <td><code>{{ ord.order_number }}</code><div class="sub-text">{{ formatDateTime(ord.created_at) }}</div></td>
            <td>{{ ord.organization?.name }}<div class="sub-text">{{ ord.installation?.name }}</div></td>
            <td>{{ ord.package?.name }}</td>
            <td>{{ formatIdr(ord.amount_idr) }}</td>
            <td>
              <span class="status-badge" :data-status="ord.payment_status">{{ ord.payment_status }}</span>
              <div class="sub-text" v-if="ord.verifier">oleh {{ ord.verifier.name }}</div>
            </td>
            <td class="actions-cell">
              <template v-if="ord.payment_status === 'pending' && hasPermission('orders.verify')">
                <button type="button" class="btn-small" @click="verifyOrder(ord, 'verified')">Verifikasi</button>
                <button type="button" class="btn-small danger" @click="verifyOrder(ord, 'rejected')">Tolak</button>
              </template>
              <span v-else>—</span>
            </td>
          </tr>
        </tbody>
      </table>
    </section>

    <AppModal :open="showPkgModal" title="Tambah Master Paket" @close="showPkgModal = false">
      <form id="mon-pkg-form" class="form-card" @submit.prevent="createPackage">
        <HisTextField v-model.trim="pkgForm.code" label="Kode Paket" placeholder="MONTHLY-90D" required />
        <HisTextField v-model.trim="pkgForm.name" label="Nama Paket" placeholder="Kontrak 90 Hari" required />
        <HisSelect
          v-model="pkgForm.billing_mode"
          label="Model Tagihan"
          :options="[
            { value: 'monthly', label: 'Kontrak Masa Berlaku', subtitle: 'Online & Offline LAN' },
            { value: 'balance', label: 'Saldo per Kunjungan', subtitle: 'Khusus Online Internet' },
          ]"
        />
        <HisTextField v-if="pkgForm.billing_mode === 'monthly'" v-model.number="pkgForm.duration_days" type="number" min="1" label="Durasi (Hari)" required />
        <HisTextField v-else v-model.number="pkgForm.quota_amount" type="number" min="1" label="Kuota Kunjungan" required />
        <HisTextField v-model.number="pkgForm.price_idr" type="number" min="0" label="Harga Paket (IDR)" required />
        <HisTextField v-model.trim="pkgForm.description" label="Deskripsi" placeholder="Keterangan paket" />
      </form>
      <template #footer>
        <button type="button" class="btn-outline-dark" @click="showPkgModal = false">Batal</button>
        <button type="submit" form="mon-pkg-form" class="btn-primary">Simpan Paket</button>
      </template>
    </AppModal>

    <AppModal :open="showOrderModal" title="Buat Order Paket" @close="showOrderModal = false">
      <form id="mon-order-form" class="form-card" @submit.prevent="createOrder">
        <HisSelect
          v-model="orderForm.installation_id"
          label="Instalasi Klien"
          searchable
          :options="installations.map((inst) => ({ value: inst.id, label: `${inst.organization?.name} · ${inst.name}`, subtitle: inst.connectivity_mode }))"
        />
        <HisSelect
          v-model="orderForm.package_id"
          label="Paket Layanan"
          searchable
          :options="packages.map((pkg) => ({ value: pkg.id, label: `${pkg.code} — ${pkg.name}`, subtitle: formatIdr(pkg.price_idr) }))"
        />
        <HisTextField v-model.trim="orderForm.payment_reference" label="Referensi Pembayaran" placeholder="No. Bukti Transfer / VA" />
        <HisTextField v-model.trim="orderForm.payment_notes" label="Catatan Pembayaran" placeholder="Keterangan transfer" />
      </form>
      <template #footer>
        <button type="button" class="btn-outline-dark" @click="showOrderModal = false">Batal</button>
        <button type="submit" form="mon-order-form" class="btn-primary">Buat Order</button>
      </template>
    </AppModal>
  </section>
</template>
