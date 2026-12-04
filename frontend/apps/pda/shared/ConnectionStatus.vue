<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { getStaffStatus } from '../../../shared/staff-status'

const state = ref<'loading' | 'online' | 'offline'>('loading')
const checkedAt = ref('')
const labels = { loading: '检测中', online: '已连接', offline: '连接失败' }

async function check() {
  state.value = 'loading'
  try {
    await getStaffStatus()
    state.value = 'online'
  } catch {
    state.value = 'offline'
  } finally {
    checkedAt.value = new Date().toLocaleTimeString('zh-CN', { hour12: false })
  }
}

onMounted(check)
</script>

<template>
  <section class="panel connection" aria-labelledby="connection-title">
    <header class="row">
      <h2 id="connection-title">作业接口</h2>
      <span class="status" :data-state="state" role="status">{{ labels[state] }}</span>
    </header>
    <code>GET /api/v1/status</code>
    <footer class="row">
      <small>上次检测 {{ checkedAt || '—' }}</small>
      <button type="button" :disabled="state === 'loading'" @click="check">重新检测</button>
    </footer>
  </section>
</template>
