<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { ArrowRight, Lock, Mail, Stethoscope } from 'lucide-vue-next';
import { AppButton, AppInput } from '@/components/ui';
import { apiFetch } from '@/lib/api';

const router = useRouter();
const identity = ref('admin.rs@rsharapansehat.id');
const password = ref('password');
const error = ref('');
const loading = ref(false);

const demoAccounts = [
  { label: 'Super Admin', email: 'superadmin@rsharapansehat.id', username: 'superadmin', password: 'password' },
  { label: 'Admin RS', email: 'admin.rs@rsharapansehat.id', username: 'admin.rs', password: 'password' },
  { label: 'Dokter', email: 'dokter@rsharapansehat.id', username: 'dokter', password: 'password' },
  { label: 'Perawat', email: 'perawat@rsharapansehat.id', username: 'perawat', password: 'password' },
  { label: 'Farmasi', email: 'farmasi@rsharapansehat.id', username: 'farmasi', password: 'password' },
  { label: 'Kasir', email: 'kasir@rsharapansehat.id', username: 'kasir', password: 'password' },
] as const;

function fillDemoAccount(account: (typeof demoAccounts)[number]) {
  identity.value = account.email;
  password.value = account.password;
  error.value = '';
}

async function submitLogin() {
  error.value = '';
  loading.value = true;
  try {
    await apiFetch('/api/login', {
      method: 'POST',
      body: JSON.stringify({ identity: identity.value, password: password.value }),
    });
    await router.push('/antrian');
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <div class="login-wrap">
    <div class="login-grid">
      <section class="login-story">
        <div class="swatch-row" aria-hidden="true">
          <span class="swatch-dot" style="background:#BCE3FF"></span>
          <span class="swatch-dot" style="background:#C4F4E4"></span>
          <span class="swatch-dot" style="background:#D8D4FE"></span>
          <span class="swatch-dot" style="background:#FFD0E1"></span>
          <span class="swatch-dot" style="background:#F6F2A9"></span>
          <span class="swatch-dot" style="background:#FEE1C5"></span>
        </div>
        <span class="pill-badge" data-tone="blue"><Stethoscope :size="13" /> SIMRS KLINIK & RUMAH SAKIT</span>
        <h2>Layanan klinis tenang, terstruktur, dan siap audit.</h2>
        <p>
          Kelola HRIS, antrean multi-layanan, asesmen awal, pemeriksaan dokter, farmasi standar Indonesia, hingga billing asuransi dalam satu alur terpadu.
        </p>
      </section>

      <form class="login-box" @submit.prevent="submitLogin">
        <div class="login-mobile-brand">
          <span class="pill-badge" data-tone="blue"><Stethoscope :size="12" /> SIMRS KLINIK & RS</span>
          <div class="swatch-row" aria-hidden="true">
            <span class="swatch-dot" style="background:#BCE3FF"></span>
            <span class="swatch-dot" style="background:#C4F4E4"></span>
            <span class="swatch-dot" style="background:#D8D4FE"></span>
            <span class="swatch-dot" style="background:#FFD0E1"></span>
            <span class="swatch-dot" style="background:#F6F2A9"></span>
            <span class="swatch-dot" style="background:#FEE1C5"></span>
          </div>
        </div>
        <h3>Masuk Staf RS</h3>
        <p class="lead">Gunakan akun staf sesuai peran operasional Anda.</p>

        <AppInput
          v-model.trim="identity"
          variant="boxed"
          type="text"
          label="Email atau Username"
          placeholder="nama@rs.id atau username"
          autocomplete="username"
          required
        >
          <template #prepend-inner><Mail :size="15" /></template>
        </AppInput>

        <AppInput
          v-model="password"
          variant="boxed"
          type="password"
          label="Kata Sandi"
          placeholder="Masukkan kata sandi"
          autocomplete="current-password"
          show-password-toggle
          :clearable="false"
          required
        >
          <template #prepend-inner><Lock :size="15" /></template>
        </AppInput>

        <p v-if="error" class="alert-err">{{ error }}</p>
        <AppButton type="submit" variant="primary" block :loading="loading">
          <span>{{ loading ? 'Memeriksa akses...' : 'Masuk ke Ruang Klinis' }}</span>
          <ArrowRight :size="15" />
        </AppButton>

        <div class="demo-panel">
          <div class="demo-panel-head">
            <span>Akun demo cepat</span>
            <span class="demo-pass">sandi: <code>password</code></span>
          </div>
          <div class="demo-pills">
            <button
              v-for="acc in demoAccounts"
              :key="acc.email"
              type="button"
              class="demo-pill"
              :class="{ 'is-active': identity === acc.email || identity === acc.username }"
              :title="`Isi otomatis ${acc.email} (${acc.username})`"
              @click="fillDemoAccount(acc)"
            >
              {{ acc.label }}
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>
</template>
