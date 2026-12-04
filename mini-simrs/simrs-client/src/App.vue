<script setup lang="ts">
import { RouterLink, RouterView } from 'vue-router';
const modules = ['Antrian', 'Rawat Jalan', 'Farmasi', 'Inventaris', 'Billing', 'HRIS'];
const slug = (label: string) => `/${label.toLowerCase().replaceAll(' ', '-')}`;
</script>
<template><div class="shell"><aside><div class="brand"><span class="brand-mark">S</span><div><strong>SIMRS</strong><small>PLATFORM KLINIS</small></div></div><p class="nav-caption">MODUL UTAMA</p><nav><RouterLink v-for="item in modules" :key="item" :to="slug(item)">{{ item }}</RouterLink></nav><div class="aside-foot"><span class="pulse"></span> Backend Laravel terpisah</div></aside><main><header><div><small>RUMAH SAKIT · OPERASIONAL</small><h1>SIMRS Client</h1></div><span class="badge">FRONTEND PREVIEW</span></header><RouterView /></main></div></template>
