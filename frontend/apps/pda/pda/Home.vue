<script setup lang="ts">
import ScannerCheck from '../shared/ScannerCheck.vue'
import ConnectionStatus from '../shared/ConnectionStatus.vue'
</script>

<template>
  <header class="bar"><div class="frame"><strong>青禾 WMS</strong><span>PDA</span></div></header>
  <main class="handheld">
    <h1>手持作业台</h1>
    <ScannerCheck />
    <ConnectionStatus />
    <a href="/admin/">打开仓库后台 ↗</a>
  </main>
</template>
