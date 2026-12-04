<script setup lang="ts">
import { Page } from '@vben/common-ui'
import { Button, Card, Input, Table } from 'ant-design-vue'
import { useAuthStore } from '#/store' 
import { computed, reactive, ref } from 'vue'
import { request, pairKey } from '#/api/wms'

const auth = useAuthStore()
const workspaces = computed(() => auth.session?.workspaces ?? [])

const empty = {owner_code: '', owner_name: '', warehouse_code: '', warehouse_name: ''}
const form = reactive({...empty})
const editing = ref(false)
const busy = ref(false)
const error = ref('')
async function save() {
  busy.value = true; error.value = ''
  try {
    await request('scope-pairs', 'POST', form)
    editing.value = false; Object.assign(form, empty); await auth.refresh()
  } catch (e) { error.value = (e as Error).message }
  finally { busy.value = false }
}
</script>
<template>
  <Page title="授权范围">
    <template #extra><Button v-if="!editing" type="primary" @click="editing = true">登记货主仓</Button></template>
    <p v-if="error" role="alert" class="mb-3 text-destructive">{{ error }}</p>
    <Card v-if="editing" title="登记货主仓">
      <form class="grid max-w-xl gap-4" @submit.prevent="save">
        <p>输入已有档案的编码和名称即可关联。首次使用的编码会建立基础档案。</p>
        <label>仓库编码<Input v-model:value="form.warehouse_code" required :maxlength="64" /></label>
        <label>仓库名称<Input v-model:value="form.warehouse_name" required :maxlength="160" /></label>
        <label>货主编码<Input v-model:value="form.owner_code" required :maxlength="64" /></label>
        <label>货主名称<Input v-model:value="form.owner_name" required :maxlength="160" /></label>
        <div class="flex gap-2"><Button type="primary" html-type="submit" :loading="busy">保存范围</Button>
          <Button :disabled="busy" @click="editing = false">取消</Button></div>
      </form>
    </Card>
    <Card v-else><p v-if="!workspaces.length">尚无可授权的货主仓。</p>
      <Table v-else :row-key="pairKey" :data-source="workspaces"
        :columns="[{ title:'仓库', dataIndex:'warehouse_name' }, { title:'货主', dataIndex:'owner_name' }]" />
    </Card>
  </Page>
</template>
