<script setup lang="ts">
import { Page } from '@vben/common-ui'
import { Button, Card, Checkbox, Input, Select, Table, Tag } from 'ant-design-vue'
import { useAuthStore } from '#/store' 
import { computed, onMounted, ref } from 'vue'
import { pairKey, request, roleNames, type Account, type StaffRole, type Grant } from '#/api/wms'

const auth = useAuthStore()
const workspaces = computed(() => auth.session?.workspaces ?? [])
const accounts = ref<Account[]>([])
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const saved = ref('')
const editing = ref(false)
const editingId = ref<number | null>(null)
const revision = ref(1)
const name = ref('')
const email = ref('')
const password = ref('')
const active = ref(true)
const grants = ref<Grant[]>([])
const selectedPair = ref('')
const role = ref<StaffRole>('operator')

async function load() {
  loading.value = true
  try { accounts.value = (await request<{accounts: Account[]}>('accounts')).accounts }
  catch (e) { error.value = (e as Error).message }
  finally { loading.value = false }
}

function edit(account?: Account) {
  error.value = ''; saved.value = ''; editing.value = true
  editingId.value = account?.id ?? null
  revision.value = account?.access_revision ?? 1
  name.value = account?.name ?? ''; email.value = account?.email ?? ''; password.value = ''
  active.value = account?.active ?? true
  grants.value = account?.grants.map(({warehouse_id, owner_id, role}) => ({warehouse_id, owner_id, role})) ?? []
  selectedPair.value = ''; role.value = 'operator'
}

function addGrant() {
  if (!selectedPair.value || grants.value.some(g => pairKey(g) === selectedPair.value && g.role === role.value)) return
  const [warehouse_id, owner_id] = selectedPair.value.split('/')
  grants.value.push({ warehouse_id: Number(warehouse_id), owner_id: Number(owner_id), role: role.value })
  selectedPair.value = ''
}

async function save() {
  if (selectedPair.value) { error.value = '请先添加已选授权，或清空授权范围选择'; return }
  busy.value = true; error.value = ''
  try {
    const data = {
      name: name.value, email: email.value, active: active.value, grants: grants.value,
      ...(password.value ? {password: password.value} : {}), access_revision: revision.value,
    }
    await request(editingId.value ? 'accounts/' + editingId.value : 'accounts', editingId.value ? 'PUT' : 'POST', data)
    editing.value = false; password.value = ''; saved.value = '账号已保存'
    await load()
  } catch (e) { error.value = (e as Error).message }
  finally { busy.value = false }
}

onMounted(load)
const columns = [
  { title: '姓名', dataIndex: 'name' }, { title: '登录邮箱', dataIndex: 'email' },
  { title: '岗位', key: 'roles' }, { title: '状态', key: 'status' }, { title: '操作', key: 'actions' },
]
const grantOptions = computed(() => workspaces.value.map(w => ({ value: pairKey(w), label: w.warehouse_name + ' / ' + w.owner_name })))
const roleOptions = (['operator', 'supervisor', 'owner_viewer'] as const).map(value => ({ value, label: roleNames[value] }))
function accountRoles(account: Account) {
  return account.is_admin ? roleNames.admin : [...new Set(account.grants.map(g => roleNames[g.role]))].join('、') || '待授权'
}
</script>

<template>
  <Page title="账号管理">
    <template #extra><Button v-if="!editing" type="primary" @click="edit()">新增账号</Button></template>
    <p v-if="error" role="alert" class="mb-3 text-destructive">{{ error }}</p>
    <p v-if="saved" role="status" class="mb-3">{{ saved }}</p>
    <Card v-if="editing" :title="editingId ? '编辑账号' : '新增账号'">
      <form class="grid max-w-xl gap-4" @submit.prevent="save">
        <label>姓名<Input v-model:value="name" required :maxlength="100" /></label>
        <label>登录邮箱<Input v-model:value="email" type="email" required :maxlength="255" /></label>
        <label>{{ editingId ? '重置密码（选填）' : '初始密码' }}<Input.Password v-model:value="password" autocomplete="new-password" :required="!editingId" :minlength="10" :maxlength="72" /></label>
        <Checkbox v-model:checked="active">启用账号</Checkbox>
        <fieldset class="grid gap-2"><legend>仓库与货主授权</legend>
          <div v-for="(grant,i) in grants" :key="pairKey(grant)+grant.role">
            {{ grantOptions.find(w => w.value === pairKey(grant))?.label || pairKey(grant) }} · {{ roleNames[grant.role] }}
            <Button size="small" @click="grants.splice(i,1)">移除</Button>
          </div>
          <template v-if="workspaces.length">
            <label>授权范围<Select v-model:value="selectedPair" aria-label="授权范围" class="w-full" :options="grantOptions" /></label>
            <label>岗位<Select v-model:value="role" aria-label="岗位" class="w-full" :options="roleOptions" /></label>
            <div><Button :disabled="!selectedPair" @click="addGrant">添加授权</Button></div>
          </template>
          <small v-else>请先在“授权范围”登记仓库和货主。</small>
        </fieldset>
        <div class="flex gap-2"><Button type="primary" html-type="submit" :loading="busy">保存账号</Button>
          <Button :disabled="busy" @click="editing=false; password=''">取消</Button></div>
      </form>
    </Card>
    <Card v-else><Table row-key="id" :data-source="accounts" :columns="columns" :loading="loading" :scroll="{ x: 650 }">
      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'roles'">{{ accountRoles(record as Account) }}</template>
        <Tag v-else-if="column.key === 'status'" :color="record.active ? 'green' : 'default'">{{ record.active ? '启用' : '停用' }}</Tag>
        <Button v-else-if="column.key === 'actions' && !record.is_admin" type="link" @click="edit(record as Account)">编辑</Button>
      </template>
    </Table></Card>
  </Page>
</template>
