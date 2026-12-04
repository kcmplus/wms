<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Page } from '@vben/common-ui';
import { Button, Card, Input, Select, Tag } from 'ant-design-vue';
import { pairKey, request, roleNames, type Workspace } from '#/api/wms';
import { useAuthStore } from '#/store';
import { getStaffStatus } from '../../../../../shared/staff-status';

const auth = useAuthStore();
const options = computed(() => (auth.session?.workspaces ?? []).map(w => ({
  value: pairKey(w), label: w.warehouse_name + ' / ' + w.owner_name,
})));
const selected = ref<string>();
const workspace = ref<Workspace>();
const error = ref('');
watch(options, pairs => {
  if (!pairs.some(p => p.value === selected.value)) selected.value = pairs[0]?.value;
}, { immediate: true });
watch(selected, async (key, _, onCleanup) => {
  let current = true;
  onCleanup(() => { current = false; });
  error.value = '';
  workspace.value = undefined;
  if (!key) return;
  const [warehouse, owner] = key.split('/');
  try {
    const data = await request<Workspace>(`warehouses/${warehouse}/owners/${owner}/workspace`);
    if (current) workspace.value = data;
  } catch (e) { if (current) error.value = (e as Error).message; }
}, { immediate: true });

const barcode = ref('');
const lastScan = ref('');
const count = ref(0);
const scanInput = ref<{ focus: () => void }>();
function scan() {
  if (!barcode.value.trim()) return;
  lastScan.value = barcode.value.trim();
  count.value++;
  barcode.value = '';
  scanInput.value?.focus();
}
const status = ref('检测中');
async function check() {
  status.value = '检测中';
  try { await getStaffStatus(); status.value = '已连接'; }
  catch { status.value = '连接失败'; }
}
onMounted(check);
</script>
<template>
  <Page title="仓库工作台">
    <template #extra><a href="/pda/">手持作业台 ↗</a></template>
    <Card title="当前货主仓" class="mb-4">
      <Select v-if="options.length" v-model:value="selected" aria-label="当前货主仓" class="w-full max-w-lg" :options="options" />
      <p v-else>{{ auth.session?.user.is_admin ? '请先在授权范围登记仓库和货主。' : '当前账号尚无可用的货主仓，请联系管理员分配。' }}</p>
      <p v-if="workspace" class="mt-2">{{ workspace.roles.map(r => roleNames[r]).join('、') }} · {{ workspace.can_approve ? '查看、作业、审批' : workspace.can_operate ? '查看、作业' : '仅查看' }}</p>
      <p v-if="error" role="alert">{{ error }}</p>
    </Card>
    <div class="grid gap-4 lg:grid-cols-2">
      <Card v-if="workspace?.can_operate || auth.session?.user.is_admin" title="扫码枪检测">
        <form class="flex gap-2" @submit.prevent="scan">
          <Input id="scan" ref="scanInput" v-model:value="barcode" aria-label="条码" autocomplete="off" placeholder="扫描或输入条码，回车确认" />
          <Button type="primary" html-type="submit" :disabled="!barcode.trim()">确认输入</Button>
        </form>
        <p v-if="lastScan" role="status" class="mt-3">第 {{ count }} 次扫码 · {{ lastScan }}</p>
      </Card>
      <Card title="作业接口">
        <Tag :color="status === '已连接' ? 'green' : 'default'">{{ status }}</Tag>
        <Button :loading="status === '检测中'" @click="check">重新检测</Button>
      </Card>
    </div>
  </Page>
</template>
