import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'

import { currentUser, loadSession } from '@/app/session'
import HomeView from '@/views/HomeView.vue'

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without signing in. */
    public?: boolean
    layout?: 'app' | 'auth'
  }
}

export const routes: RouteRecordRaw[] = [
  { path: '/', name: 'home', component: HomeView },
  {
    path: '/login',
    name: 'login',
    component: () => import('@/views/LoginView.vue'),
    meta: { public: true, layout: 'auth' },
  },
  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    component: () => import('@/views/NotFoundView.vue'),
    meta: { public: true },
  },
]

export function createAppRouter() {
  const router = createRouter({ history: createWebHistory(import.meta.env.BASE_URL), routes })

  // UX only: the backend authorises every request; this just sends signed-out visitors to the login page.
  router.beforeEach(async (to) => {
    await loadSession()
    if (!to.meta.public && !currentUser.value) {
      return { name: 'login', query: to.fullPath === '/' ? {} : { redirect: to.fullPath } }
    }
    if (to.name === 'login' && currentUser.value) {
      return { name: 'home' }
    }
    return true
  })

  return router
}

export default createAppRouter()
