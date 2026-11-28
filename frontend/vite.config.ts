import { fileURLToPath, URL } from 'node:url'

import tailwindcss from '@tailwindcss/vite'
import vue from '@vitejs/plugin-vue'
import { defineConfig, loadEnv } from 'vite'
import vueDevTools from 'vite-plugin-vue-devtools'

// https://vite.dev/config/
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd())
  // Dev server proxies backend paths to the Herd site, so the portal and API share one origin (ADR-0003).
  const backend = env.VITE_DEV_API_PROXY || 'http://cloud-platform.test'
  const proxied = { target: backend, changeOrigin: true }

  return {
    plugins: [vue(), vueDevTools(), tailwindcss()],
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url)),
        // shadcn-vue's CLI imports the class helper as `cn`; keep its generated files unmodified.
        cn: fileURLToPath(new URL('./src/lib/utils.ts', import.meta.url)),
      },
    },
    server: {
      proxy: { '/api': proxied, '/sanctum': proxied },
    },
  }
})
