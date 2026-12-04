import type { RouteRecordRaw } from 'vue-router';
import { catalogs, type Kind } from '#/views/wms/master/catalog';

export default [{
  name: 'MasterData', path: '/wms/master',
  meta: { title: '基础资料', icon: 'lucide:warehouse', authority: ['admin'], order: 1 },
  children: (Object.keys(catalogs) as Kind[]).map(kind => ({
    name: `Master-${kind}`, path: `/wms/master/${kind}`,
    component: () => import('#/views/wms/master/MasterPage.vue'),
    props: { kind },
    meta: { title: catalogs[kind].name + '管理', authority: ['admin'] },
  })),
}] satisfies RouteRecordRaw[];
