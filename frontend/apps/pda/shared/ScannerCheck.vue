<script setup lang="ts">
import { ref } from 'vue'

const input = ref<HTMLInputElement>()
const barcode = ref('')
const lastScan = ref('')
const scans = ref(0)

function recordScan() {
  const value = barcode.value.trim()
  if (!value) return
  lastScan.value = value
  scans.value++
  barcode.value = ''
  input.value?.focus()
}
</script>

<template>
  <section class="panel">
    <h2>扫码枪检测</h2>
    <p>点击输入框后扫码，按回车确认。检测记录仅保存在当前页面。</p>
    <form @submit.prevent="recordScan">
      <label for="scan">条码</label>
      <input id="scan" ref="input" v-model="barcode" autocomplete="off" placeholder="扫描或输入条码">
      <button type="submit" class="primary" :disabled="!barcode.trim()">确认输入</button>
    </form>
    <p v-if="lastScan" role="status" class="scan-result">第 {{ scans }} 次扫码 · <strong>{{ lastScan }}</strong></p>
  </section>
</template>
