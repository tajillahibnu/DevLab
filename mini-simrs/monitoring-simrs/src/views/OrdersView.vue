<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { apiFetch, formatDateTime, formatIdr, hasPermission } from '../lib/api';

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

    <div class="two-col" v-if="hasPermission('packages.manage') || hasPermission('orders.create')">
      <form v-if="hasPermission('packages.manage')" class="surface-card form-card" @submit.prevent="createPackage">
        <h3>Tambah Master Paket</h3>
        <div class="form-grid">
          <label>Kode Paket<input v-model.trim="pkgForm.code" required placeholder="MONTHLY-90D" /></label>
          <label>Nama Paket<input v-model.trim="pkgForm.name" required placeholder="Kontrak 90 Hari" /></label>
          <label>Model Tagihan
            <select v-model="pkgForm.billing_mode">
              <option value="monthly">Kontrak Masa Berlaku (Online & Offline)</option>
              <option value="balance">Saldo per Kunjungan (Khusus Online)</option>
            </select>
          </label>
          <label v-if="pkgForm.billing_mode === 'monthly'">Durasi (Hari)
            <input v-model.number="pkgForm.duration_days" type="number" min="1" required />
          </label>
          <label v-else>Kuota Kunjungan
            <input v-model.number="pkgForm.quota_amount" type="number" min="1" required />
          </label>
          <label>Harga (IDR)<input v-model.number="pkgForm.price_idr" type="number" min="0" required /></label>
          <label>Deskripsi<input v-model.trim="pkgForm.description" placeholder="Keterangan paket" /></label>
        </div>
        <button class="btn-primary" type="submit">Simpan Paket</button>
      </form>

      <form v-if="hasPermission('orders.create')" class="surface-card form-card" @submit.prevent="createOrder">
        <h3>Buat Order Paket</h3>
        <div class="form-grid">
          <label>Instalasi Klien
            <select v-model="orderForm.installation_id" required>
              <option v-for="inst in installations" :key="inst.id" :value="inst.id">
                {{ inst.organization?.name }} · {{ inst.name }} ({{ inst.connectivity_mode }})
              </option>
            </select>
          </label>
          <label>Paket
            <select v-model="orderForm.package_id" required>
              <option v-for="pkg in packages" :key="pkg.id" :value="pkg.id">
                {{ pkg.code }} — {{ pkg.name }} ({{ formatIdr(pkg.price_idr) }})
              </option>
            </select>
          </label>
          <label>Referensi Pembayaran<input v-model.trim="orderForm.payment_reference" placeholder="No. Bukti Transfer / VA" /></label>
          <label>Catatan<input v-model.trim="orderForm.payment_notes" placeholder="Keterangan transfer" /></label>
        </div>
        <button class="btn-primary" type="submit">Buat Order</button>
      </form>
    </div>

    <section class="surface-card">
      <div class="card-head"><h3>Master Paket Tersedia ({{ packages.length }})</h3></div>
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
  </section>
</template>
