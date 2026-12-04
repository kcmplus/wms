import type { RouteRecordRaw } from 'vue-router';

export default [
  { name: 'Workspace', path: '/workspace', component: () => import('#/views/wms/Workbench.vue'),
    meta: { title: '仓库工作台', icon: 'lucide:warehouse', affixTab: true, order: 0 } },
  { name: 'Accounts', path: '/accounts', component: () => import('#/views/wms/AccountManager.vue'),
    meta: { title: '账号管理', icon: 'lucide:users', authority: ['admin'], order: 1 } },
  { name: 'Scopes', path: '/scopes', component: () => import('#/views/wms/ScopeManager.vue'),
    meta: { title: '授权范围', icon: 'lucide:key-round', authority: ['admin'], order: 2 } },
] satisfies RouteRecordRaw[];
