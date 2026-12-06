<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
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
    <form class="login-box" @submit.prevent="submitLogin">
      <div class="brand">
        <span class="brand-mark">S</span>
        <div><strong>SIMRS Client</strong><small>INSTALASI LOKAL RUMAH SAKIT</small></div>
      </div>
      <h2>Masuk ke Ruang Klinis</h2>
      <p>Gunakan akun staf RS sesuai peran operasional (Admin RS, Dokter, Farmasi, Kasir).</p>

      <label>Email Staf<input v-model.trim="email" type="email" required /></label>
      <label>Kata Sandi<input v-model="password" type="password" required /></label>

      <p v-if="error" class="alert-err">{{ error }}</p>
      <button class="btn-primary" type="submit" :disabled="loading">{{ loading ? 'Memeriksa...' : 'Masuk' }}</button>

      <small class="demo-hint">
        Demo seeded: <code>admin.rs@rsharapansehat.id</code>, <code>dokter@rsharapansehat.id</code>, <code>farmasi@rsharapansehat.id</code>, <code>kasir@rsharapansehat.id</code> (sandi: <code>password</code>)
      </small>
    </form>
  </div>
</template>
