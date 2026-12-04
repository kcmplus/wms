import { defineOverridesPreferences } from '@vben/preferences';
import logo from './assets/warehouse.svg';

export const overridesPreferences = defineOverridesPreferences({
  app: { name: import.meta.env.VITE_APP_TITLE, defaultHomePath: '/workspace', defaultAvatar: logo, enableCheckUpdates: false },
  logo: { source: logo },
  copyright: { enable: false },
  widget: { notification: false, lockScreen: false, languageToggle: false },
  shortcutKeys: { globalLockScreen: false },
  theme: { mode: 'light' },
  tabbar: { persist: false, keepAlive: false },
});
