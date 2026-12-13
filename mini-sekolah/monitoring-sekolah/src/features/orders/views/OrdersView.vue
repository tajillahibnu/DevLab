<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Package, ShoppingBag } from 'lucide-vue-next';
import { PageHeader } from '@/components/ui';
import { apiFetch, formatDateTime, formatIdr, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import OrderFormModal from '../components/OrderFormModal.vue';
import PackageFormModal from '../components/PackageFormModal.vue';

const showPkgModal = ref(false);
const showOrderModal = ref(false);

const packages = ref<any[]>([]);
const orders = ref<any[]>([]);
const installations = ref<any[]>([]);
const error = ref('');
const notice = ref('');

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
  } catch (err: any) {
    error.value = err.message;
  }
}

async function handleSaved(message: string) {
  notice.value = message;
  await loadAll();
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

const searchQuery = useHeaderSearch('Cari paket, nomor order, atau sekolah...');

const filteredPackages = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return packages.value;
  return packages.value.filter((pkg) =>
    [pkg.code, pkg.name, pkg.billing_mode]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

const filteredOrders = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return orders.value;
  return orders.value.filter((ord) =>
    [ord.order_number, ord.organization?.name, ord.installation?.name, ord.package?.name, ord.payment_status]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

onMounted(loadAll);

useHeaderCreateActions(() => {
  const actions = [];
  if (hasPermission('orders.create')) {
    actions.push({
      id: 'order',
      label: 'Buat Order',
      subtitle: 'Pesanan paket layanan untuk instalasi klien',
      icon: ShoppingBag,
      onClick: () => {
        showOrderModal.value = true;
      },
    });
  }
  if (hasPermission('packages.manage')) {
    actions.push({
      id: 'pkg',
      label: 'Tambah Paket',
      subtitle: 'Master paket kontrak atau kuota rapor/dokumen',
      icon: Package,
      onClick: () => {
        showPkgModal.value = true;
      },
    });
  }
  return actions;
});
</script>

<template>
  <section class="stack">
    <PageHeader />

    <div class="hero-banner">
      <div>
        <span class="hero-eyebrow">KOMERSIAL, PAKET &amp; PEMBAYARAN</span>
        <h2>Paket Lisensi &amp; Verifikasi Order</h2>
        <p>Atur master paket kontrak maupun kuota dokumen/rapor, buat order layanan untuk sekolah klien, dan verifikasi pembayaran sebelum aktivasi diterbitkan.</p>
      </div>
    </div>

    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <section class="card">
      <div class="card-head">
        <h3>Master Paket Tersedia ({{ filteredPackages.length }})</h3>
        <span class="pill-badge" data-tone="yellow"><Package :size="12" /> {{ filteredPackages.length }} PAKET</span>
      </div>
      <table class="data-table">
        <thead>
          <tr><th>Kode</th><th>Nama</th><th>Model</th><th>Kuota / Durasi</th><th>Harga</th></tr>
        </thead>
        <tbody>
          <tr v-for="pkg in filteredPackages" :key="pkg.id">
            <td><code>{{ pkg.code }}</code></td>
            <td>{{ pkg.name }}</td>
            <td>{{ pkg.billing_mode === 'balance' ? 'Saldo (Online Only)' : 'Kontrak Masa Berlaku' }}</td>
            <td>{{ pkg.billing_mode === 'balance' ? `${pkg.quota_amount} dokumen` : `${pkg.duration_days} hari` }}</td>
            <td>{{ formatIdr(pkg.price_idr) }}</td>
          </tr>
        </tbody>
      </table>
    </section>

    <section class="card">
      <div class="card-head">
        <h3>Daftar Order &amp; Verifikasi Pembayaran ({{ filteredOrders.length }})</h3>
        <span class="pill-badge" data-tone="blue"><ShoppingBag :size="12" /> {{ filteredOrders.length }} ORDER</span>
      </div>
      <table class="data-table">
        <thead>
          <tr><th>No. Order</th><th>Instalasi</th><th>Paket</th><th>Nominal</th><th>Status</th><th>Aksi</th></tr>
        </thead>
        <tbody>
          <tr v-for="ord in filteredOrders" :key="ord.id">
            <td><code>{{ ord.order_number }}</code><div class="sub-text">{{ formatDateTime(ord.created_at) }}</div></td>
            <td>{{ ord.organization?.name }}<div class="sub-text">{{ ord.installation?.name }}</div></td>
            <td>{{ ord.package?.name }}</td>
            <td>{{ formatIdr(ord.amount_idr) }}</td>
            <td>
              <span class="status-badge" :data-status="ord.payment_status">{{ ord.payment_status }}</span>
              <div v-if="ord.verifier" class="sub-text">oleh {{ ord.verifier.name }}</div>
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

    <PackageFormModal :open="showPkgModal" @close="showPkgModal = false" @saved="handleSaved" />
    <OrderFormModal
      :open="showOrderModal"
      :installations="installations"
      :packages="packages"
      @close="showOrderModal = false"
      @saved="handleSaved"
    />
  </section>
</template>
