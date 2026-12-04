import { createApp, h } from 'vue'
import { createRouter, createWebHashHistory, RouterView } from 'vue-router'
import Home from './Home.vue'
import '../shared/base.css'

const router = createRouter({
  history: createWebHashHistory('/pda/'),
  routes: [{ path: '/', component: Home }, { path: '/:unknown(.*)*', redirect: '/' }],
})

createApp({ render: () => h(RouterView) }).use(router).mount('#app')
