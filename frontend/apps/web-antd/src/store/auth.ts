import type { Session } from '#/api/wms';
import { ref } from 'vue';
import { defineStore } from 'pinia';
import { message } from 'ant-design-vue';
import { LOGIN_PATH } from '@vben/constants';
import { resetAllStores, useUserStore } from '@vben/stores';
import { ApiError, csrfCookie, request } from '#/api/wms';
import logo from '#/assets/warehouse.svg';
import { router, resetRoutes } from '#/router';

export const useAuthStore = defineStore('auth', () => {
  const session = ref<null | Session>(null);
  const initialized = ref(false);
  const loginLoading = ref(false);
  const error = ref('');
  let version = 0;
  let restoring: Promise<void> | undefined;

  function $reset() {
    version++;
    session.value = null;
    initialized.value = true;
    error.value = '';
  }

  async function refresh() {
    const revision = version;
    const data = await request<Session>('session');
    if (revision !== version) return;
    session.value = data;
    useUserStore().setUserInfo({
      avatar: logo, username: data.user.email, realName: data.user.name,
      userId: String(data.user.id), roles: data.user.is_admin ? ['admin'] : ['staff'],
    });
  }

  async function restore() {
    if (initialized.value) return;
    restoring ??= refresh().catch((e: unknown) => {
      if (!(e instanceof ApiError && e.status === 401)) error.value = (e as Error).message;
    }).finally(() => { initialized.value = true; restoring = undefined; });
    await restoring;
  }

  function loginTarget() {
    const target = router.currentRoute.value.query.redirect;
    return typeof target === 'string' && target.startsWith('/') && !target.startsWith('//') && !target.startsWith('/auth')
      ? target : '/workspace';
  }

  async function authLogin(values: Record<string, any>) {
    if (loginLoading.value) return;
    error.value = '';
    loginLoading.value = true;
    try {
      await csrfCookie();
      await request('login', 'POST', { email: values.username, password: values.password });
      await refresh();
      await router.replace(loginTarget());
    } catch (e) { error.value = (e as Error).message; }
    finally { loginLoading.value = false; }
  }

  function endSession(keepLocation = true) {
    const current = router.currentRoute.value;
    resetAllStores();
    resetRoutes();
    return router.replace({ path: LOGIN_PATH, query: keepLocation && current.path !== LOGIN_PATH ? { redirect: current.fullPath } : {} });
  }

  async function logout() {
    try { await request('logout', 'POST'); await endSession(false); }
    catch (e) { message.error((e as Error).message); }
  }

  return { $reset, session, error, initialized, loginLoading, restore, refresh, authLogin, endSession, logout, loginTarget };
});
