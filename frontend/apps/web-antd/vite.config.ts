import { fileURLToPath } from 'node:url';
import { defineConfig } from '@vben/vite-config';

export default defineConfig(async (env) => ({
  application: { nitroMock: false, archiver: false },
  vite: {
    base: env?.command === 'build' ? '/build/admin/' : '/admin/',
    build: { outDir: fileURLToPath(new URL('../../../backend/public/build/admin', import.meta.url)), emptyOutDir: true },
    server: {
      host: '127.0.0.1',
      strictPort: true,
      proxy: Object.fromEntries(['/api', '/sanctum'].map(path => [path, process.env.WMS_API_ORIGIN || 'http://127.0.0.1:8000'])),
    },
  },
}));
