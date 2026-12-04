<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Alert, Button, Card, Form, FormItem, Input, Modal, Select, Switch, Table, Tag, message } from 'ant-design-vue';
import { Page } from '@vben/common-ui';
import { request } from '#/api/wms';
import { useAuthStore } from '#/store';
import { catalogs, sections, type Field, type Kind, type MasterRow, type Schema, type Value, type Values } from './catalog';

const props = defineProps<{ kind: Kind }>();
const config = catalogs[props.kind];
const base = 'master/' + props.kind;
const auth = useAuthStore();
const schema = ref<Schema>();
const rows = ref<MasterRow[]>([]);
const filters = ref<Values>({});
const applied = ref<Values>({});
const page = ref(1);
const size = ref(20);
const total = ref(0);
const loading = ref(false);
const busy = ref(false);
const listError = ref('');
const formError = ref('');
const mode = ref<'add'|'edit'|'detail'>();
const current = ref<MasterRow>();
const form = ref<Values>({});
const statusRow = ref<MasterRow>();
let version = 0;
const specialLabels: Record<string,string> = { active:'状态', full_address:'地址完整展示', updated_at:'最后修改时间', editor_name:'最后修改人', actions:'操作' };
const label = (key: string) => specialLabels[key] ?? schema.value?.fields[key]?.label ?? key;
const codeKey = props.kind === 'skus' ? 'sku_code' : 'code';
const columns = computed(() => [...config.columns,'updated_at','editor_name','actions'].map(key => ({
  title: label(key), key, dataIndex:key, width: key === 'actions' ? 145 : key === 'updated_at' || key === 'full_address' ? 200 : undefined,
})));
const groups = computed(() => {
  const result: Record<string,Record<string,Field>> = {};
  for (const [key,field] of Object.entries(schema.value?.fields ?? {})) (result[sections[key] ?? '基础信息'] ??= {})[key] = field;
  return result;
});
function options(key: string, editing: boolean) {
  if (key === 'active') return [{value:1,label:'启用'},{value:0,label:'停用'}];
  const field = schema.value?.fields[key];
  if (field?.options) return Object.entries(field.options).map(([value,label]) => ({value,label}));
  const source = field?.source;
  const warehouse = editing ? form.value.warehouse_id : filters.value.warehouse_id;
  return (schema.value?.options[source ?? ''] ?? []).filter(item => {
    if (editing && !item.active && item.id !== current.value?.[key]) return false;
    if (source === 'zones') return !warehouse ? !editing : item.warehouse_id === warehouse;
    if (source === 'receiving' || source === 'shipping') return item.warehouse_id === current.value?.id;
    return true;
  }).map(item => ({ value:item.id,label:item.code + ' · ' + item.name }));
}
function display(key: string, row: Values) {
  if (key === 'full_address') return ['country','region','city','district','address','address2','postal_code'].map(k=>row[k]).filter(Boolean).join(' · ') || '—';
  const v = row[key], field = schema.value?.fields[key];
  if (v === undefined || v === null || v === '') return '—';
  if (key === 'updated_at') return new Date(String(v)).toLocaleString('zh-CN',{hour12:false});
  if (field?.source) {
    const item = schema.value?.options[field.source]?.find(i => i.id === v);
    return item ? item.code + ' · ' + item.name : String(v);
  }
  if (field?.type === 'switch') return v ? '是' : '否';
  return field?.options?.[String(v)] ?? String(v);
}
async function load(refreshOptions = false) {
  const seq = ++version;
  loading.value = true; listError.value = '';
  const params = new URLSearchParams({ page:String(page.value), per_page:String(size.value) });
  for (const [k,v] of Object.entries(applied.value)) if (v !== undefined && v !== null && v !== '') params.set(k,String(v));
  try {
    const [metadata,data] = await Promise.all([
      refreshOptions || !schema.value ? request<Schema>(base+'/schema') : schema.value,
      request<{data:MasterRow[];total:number}>(base+'?'+params),
    ]);
    if (seq === version) { schema.value = metadata; rows.value = data.data; total.value = data.total; }
  } catch (e) { if (seq === version) listError.value = (e as Error).message; }
  finally { if (seq === version) loading.value = false; }
}
function search(reset = false) {
  if (reset) filters.value = {};
  applied.value = {...filters.value}; page.value = 1; void load(true);
}
function open(action: 'add'|'edit'|'detail', row?: MasterRow) {
  current.value = row; formError.value = '';
  form.value = Object.fromEntries(Object.entries(schema.value!.fields).map(([k,f]) => [k, row ? (row[k] ?? (action === 'edit' ? f.default : null) ?? null) : f.default ?? null]));
  mode.value = action;
}
function selectValue(value: unknown) {
  return typeof value === 'string' || typeof value === 'number' ? value : undefined;
}
function update(key: string, value: Value | undefined, editing: boolean) {
  const values = editing ? form.value : filters.value;
  values[key] = value ?? null;
  if (key === 'warehouse_id') values.zone_id = null;
  if (editing && key === 'location_type') values.purpose = value === 'staging' ? 'receiving' : 'storage';
  if (editing && key === 'expiry_tracked' && value) values.lot_tracked = true;
}
async function afterWrite() {
  await load(true);
  if (['warehouses','customers'].includes(props.kind)) {
    try { await auth.refresh(); } catch (e) { listError.value = (e as Error).message; }
  }
}
async function save() {
  if (busy.value || mode.value === 'detail') return;
  busy.value = true; formError.value = '';
  try {
    const row = current.value;
    await request(row ? base+'/'+row.id : base, row ? 'PUT' : 'POST', {...form.value, revision:row?.revision});
    mode.value = undefined; message.success('档案已保存');
    if (!row) page.value = 1;
    await afterWrite();
  } catch (e) { formError.value = (e as Error).message; }
  finally { busy.value = false; }
}
async function changeStatus() {
  const row = statusRow.value;
  if (!row || busy.value) return;
  busy.value = true; formError.value = '';
  try {
    await request(base+'/'+row.id+'/status','PATCH',{ active:!row.active, revision:row.revision });
    statusRow.value = undefined; message.success('状态已更新'); await afterWrite();
  } catch (e) { formError.value = (e as Error).message; }
  finally { busy.value = false; }
}
onMounted(()=>load(true));
</script>
<template>
  <Page :title="config.name+'管理'">
    <template #extra><Button type="primary" :disabled="!schema" @click="open('add')">新增{{ config.name }}</Button></template>
    <Alert v-if="listError" class="mb-3" type="error" show-icon :message="listError" />
    <Card size="small" class="mb-3">
      <form class="flex flex-wrap items-end gap-3" @submit.prevent="search()">
        <label v-for="key in schema?.filters" :key="key" class="grid gap-1">{{ label(key) }}
          <Select v-if="key === 'active' || ['select','reference'].includes(schema!.fields[key]!.type)"
            :aria-label="label(key)" class="min-w-36" allow-clear show-search option-filter-prop="label" placeholder="全部"
            :value="selectValue(filters[key])" :options="options(key,false)" @update:value="v=>update(key,selectValue(v),false)" />
          <Input v-else v-model:value="filters[key] as string" allow-clear :placeholder="'请输入'+label(key)" />
        </label>
        <Button type="primary" html-type="submit">查询</Button><Button @click="search(true)">重置</Button>
      </form>
    </Card>
    <Card size="small"><Table row-key="id" size="middle" :columns="columns" :data-source="rows" :loading="loading" :scroll="{x:'max-content'}"
      :pagination="{current:page,pageSize:size,total,showSizeChanger:true,showTotal:(n:number)=>'共 '+n+' 条'}"
      @change="p=>{page=p.current ?? 1;size=p.pageSize ?? 20;load()}">
      <template #bodyCell="{column,record}">
        <Button v-if="column.key === codeKey" class="!px-0" type="link" @click="open('detail',record as MasterRow)">{{ record[codeKey] }}</Button>
        <Tag v-else-if="column.key === 'active'" :color="record.active?'green':'default'">{{ record.active?'启用':'停用' }}</Tag>
        <template v-else-if="column.key === 'actions'">
          <Button size="small" type="link" @click="open('edit',record as MasterRow)">编辑</Button>
          <Button size="small" type="link" @click="statusRow=record as MasterRow;formError=''">{{ record.active?'停用':'启用' }}</Button>
        </template>
        <template v-else>{{ display(String(column.key),record as MasterRow) }}</template>
      </template>
    </Table></Card>

    <Modal :open="!!mode" :title="(mode==='detail'?'查看':mode==='edit'?'编辑':'新增')+config.name" :width="800"
      :footer="null" :closable="!busy" :mask-closable="false" :keyboard="!busy" destroy-on-close @cancel="mode=undefined">
      <Form v-if="mode" :model="form" layout="vertical" @finish="save">
        <section v-for="(fields,title) in groups" :key="title" class="mb-4">
          <h3 class="mb-3 border-b pb-2 font-semibold">{{ title }}</h3>
          <div class="grid gap-x-4 sm:grid-cols-2">
            <FormItem v-for="(field,key) in fields" :key="key" :label="field.label" :html-for="'master-'+key"
              :required="mode!=='detail' && field.rules.startsWith('required')">
              <span v-if="mode==='detail'">{{ display(String(key),form) }}</span>
              <Switch v-else-if="field.type==='switch'" :id="'master-'+key" :checked="!!form[key]" @update:checked="v=>update(String(key),v,true)" />
              <Select v-else-if="field.type==='reference' || field.type==='select'" :id="'master-'+key" :aria-label="field.label" show-search option-filter-prop="label"
                :disabled="(mode==='edit' && !!field.fixed) || (String(key)==='zone_id' && !form.warehouse_id) || (['receiving','shipping'].includes(field.source ?? '') && !current)"
                :value="selectValue(form[key])" :allow-clear="!field.rules.startsWith('required')" :options="options(String(key),true)" @update:value="v=>update(String(key),selectValue(v),true)" />
              <Input.TextArea v-else-if="field.type==='textarea'" :id="'master-'+key" v-model:value="form[key] as string" :rows="2" />
              <Input v-else :id="'master-'+key" v-model:value="form[key] as string" :type="field.type==='number'?'number':'text'" :step="field.rules.includes('decimal')?'0.0001':'1'"
                :disabled="mode==='edit' && !!field.fixed" :required="field.rules.startsWith('required')" />
            </FormItem>
          </div>
        </section>
        <Alert v-if="formError" type="error" show-icon :message="formError" class="mb-3" />
        <div class="sticky bottom-0 flex justify-end gap-2 bg-background py-2">
          <Button :disabled="busy" @click="mode=undefined">{{ mode==='detail'?'关闭':'取消' }}</Button>
          <Button v-if="mode!=='detail'" html-type="submit" type="primary" :loading="busy">保存</Button>
        </div>
      </Form>
    </Modal>
    <Modal :open="!!statusRow" :title="(statusRow?.active?'停用':'启用')+config.name" ok-text="确认" cancel-text="取消"
      :confirm-loading="busy" :closable="!busy" :mask-closable="false" @ok="changeStatus" @cancel="!busy && (statusRow=undefined)">
      <p>确认{{ statusRow?.active?'停用':'启用' }}「{{ statusRow?.[codeKey] }}」？</p>
      <Alert v-if="formError" type="error" show-icon :message="formError" />
    </Modal>
  </Page>
</template>
