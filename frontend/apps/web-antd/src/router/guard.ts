import type { Router } from 'vue-router';

import { LOGIN_PATH } from '@vben/constants';
import { preferences } from '@vben/preferences';
import { useAccessStore, useUserStore } from '@vben/stores';
import { startProgress, stopProgress } from '@vben/utils';

import { accessRoutes } from '#/router/routes';
import { useAuthStore } from '#/store';

import { generateAccess } from './access';

/**
 * 通用守卫配置
 * @param router
 */
function setupCommonGuard(router: Router) {
  // 记录已经加载的页面
  const loadedPaths = new Set<string>();

  router.beforeEach((to) => {
    to.meta.loaded = loadedPaths.has(to.path);

    // 页面加载进度条
    if (!to.meta.loaded && preferences.transition.progress) {
      startProgress();
    }
    return true;
  });

  router.afterEach((to) => {
    // 记录页面是否加载,如果已经加载，后续的页面切换动画等效果不在重复执行

    loadedPaths.add(to.path);

    // 关闭页面加载进度条
    if (preferences.transition.progress) {
      stopProgress();
    }
  });
}

/**
 * 权限访问守卫配置
 * @param router
 */
function setupAccessGuard(router: Router) {
  router.beforeEach(async (to) => {
    const auth = useAuthStore();
    await auth.restore();
    if (!auth.session) {
      return to.path === LOGIN_PATH || { path: LOGIN_PATH, query: { redirect: to.fullPath }, replace: true };
    }
    if (to.path === LOGIN_PATH) return auth.loginTarget();

    const access = useAccessStore();
    if (!access.isAccessChecked) {
      const { accessibleMenus, accessibleRoutes } = await generateAccess({
        roles: useUserStore().userRoles, router, routes: accessRoutes,
      });
      access.setAccessMenus(accessibleMenus);
      access.setAccessRoutes(accessibleRoutes);
      access.setIsAccessChecked(true);
      return { path: to.path, query: to.query, hash: to.hash, replace: true };
    }
    if (to.name === 'FallbackNotFound' && accessRoutes.some(route => route.path === to.path)) {
      return preferences.app.defaultHomePath;
    }
    return true;
  });
}

/**
 * 项目守卫配置
 * @param router
 */
function createRouterGuard(router: Router) {
  /** 通用 */
  setupCommonGuard(router);
  /** 权限访问 */
  setupAccessGuard(router);
}

export { createRouterGuard };
