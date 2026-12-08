<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { ArrowRight, Lock, Mail, Stethoscope } from 'lucide-vue-next';
import { HisTextField } from '../components/his';
import { apiFetch } from '../lib/api';

const router = useRouter();
const email = ref('admin.rs@rsharapansehat.id');
const password = ref('password');
const error = ref('');
const loading = ref(false);

async function submitLogin() {
  error.value = '';
  loading.value = true;
  try {
    await apiFetch('/api/login', {
      method: 'POST',
      body: JSON.stringify({ email: email.value, password: password.value }),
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
        <h3>Masuk Staf RS</h3>
        <p class="lead">Gunakan akun staf sesuai peran operasional Anda.</p>

        <HisTextField
          v-model.trim="email"
          type="email"
          label="Email Staf"
          placeholder="nama@rs.id"
          autocomplete="username"
          required
        >
          <template #prepend-inner><Mail :size="15" /></template>
        </HisTextField>

        <HisTextField
          v-model="password"
          type="password"
          label="Kata Sandi"
          placeholder="Masukkan kata sandi"
          autocomplete="current-password"
          show-password-toggle
          :clearable="false"
          required
        >
          <template #prepend-inner><Lock :size="15" /></template>
        </HisTextField>

        <p v-if="error" class="alert-err">{{ error }}</p>
        <button class="btn-primary" style="width:100%;justify-content:center" type="submit" :disabled="loading">
          <span>{{ loading ? 'Memeriksa akses...' : 'Masuk ke Ruang Klinis' }}</span>
          <ArrowRight :size="15" />
        </button>

        <small class="demo-hint">
          Demo seeded: <code>admin.rs@rsharapansehat.id</code>, <code>dokter@rsharapansehat.id</code>, <code>perawat@rsharapansehat.id</code>, <code>farmasi@rsharapansehat.id</code>, <code>kasir@rsharapansehat.id</code> (sandi: <code>password</code>)
        </small>
      </form>
    </div>
  </div>
</template>
