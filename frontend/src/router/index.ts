import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'

import type { OfferingCategory } from '@/api/types'
import { loadOnboarding } from '@/app/onboarding'
import { currentUser, loadSession } from '@/app/session'
import DashboardView from '@/features/dashboard/DashboardView.vue'

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without signing in. */
    public?: boolean
    /** Only for signed-out visitors (sign-in, forgotten password). */
    guestOnly?: boolean
    layout?: 'app' | 'auth' | 'onboarding'
    /** i18n key of the page name in the header breadcrumb. */
    crumb?: string
  }
}

const CATEGORIES: OfferingCategory[] = ['compute', 'storage', 'network', 'vpc', 'public_ip']

export const routes: RouteRecordRaw[] = [
  { path: '/', name: 'home', meta: { crumb: 'nav.dashboard' }, component: DashboardView },
  { path: '/compute', name: 'compute', meta: { crumb: 'nav.compute' }, component: () => import('@/features/compute/InstancesView.vue') },
  { path: '/compute/:id', name: 'compute.detail', meta: { crumb: 'nav.compute' }, component: () => import('@/features/compute/InstanceDetailView.vue'), props: true },
  {
    path: '/volumes',
    name: 'volumes', meta: { crumb: 'nav.volumes' },
    component: () => import('@/features/resources/ResourceListView.vue'),
    props: {
      title: 'resources.volumes',
      description: 'resources.volumesDescription',
      tabs: [
        { key: 'volumes', label: 'resources.volumes', type: 'storage.volume', detail: 'size_gb' },
        { key: 'snapshots', label: 'resources.type.storage.snapshot', type: 'storage.snapshot', detail: 'created_at' },
        { key: 'backups', label: 'resources.type.storage.backup', type: 'storage.backup', detail: 'created_at' },
      ],
    },
  },
  {
    path: '/networking',
    name: 'networking', meta: { crumb: 'nav.networking' },
    component: () => import('@/features/resources/ResourceListView.vue'),
    props: {
      title: 'resources.networking',
      description: 'resources.networkingDescription',
      tabs: [
        { key: 'networks', label: 'resources.networks', type: 'network.network', detail: 'cidr' },
        { key: 'vpcs', label: 'resources.vpcs', type: 'network.vpc', detail: 'cidr' },
        { key: 'ips', label: 'resources.ips', type: 'network.public_ip', detail: 'ip_address' },
        { key: 'firewall', label: 'resources.firewall', type: 'network.firewall_rule', detail: 'source_cidrs' },
      ],
    },
  },
  { path: '/resources/:id', name: 'resource', meta: { crumb: 'common.details' }, component: () => import('@/features/resources/ResourceDetailView.vue'), props: true },
  { path: '/orders', name: 'orders', meta: { crumb: 'nav.orders' }, component: () => import('@/features/orders/OrdersView.vue') },
  { path: '/orders/:id', name: 'order', meta: { crumb: 'nav.orders' }, component: () => import('@/features/orders/OrderDetailView.vue'), props: true },
  {
    path: '/create/:category',
    name: 'create', meta: { crumb: 'nav.create' },
    component: () => import('@/features/orders/CreateView.vue'),
    props: true,
    beforeEnter: (to) => (CATEGORIES.includes(to.params.category as OfferingCategory) ? true : { name: 'not-found', params: { pathMatch: ['create'] } }),
  },
  { path: '/account', name: 'account', meta: { crumb: 'nav.account' }, component: () => import('@/features/account/AccountView.vue') },
  { path: '/developer', name: 'developer', meta: { crumb: 'nav.developer' }, component: () => import('@/features/developer/DeveloperView.vue') },
  { path: '/catalog', name: 'catalog', meta: { crumb: 'nav.catalog' }, component: () => import('@/features/catalog/CatalogView.vue') },
  { path: '/billing', name: 'billing', meta: { crumb: 'nav.billing' }, component: () => import('@/features/billing/BillingView.vue') },
  { path: '/team', name: 'team', meta: { crumb: 'nav.team' }, component: () => import('@/features/team/TeamView.vue') },
  { path: '/support', name: 'support', meta: { crumb: 'nav.support' }, component: () => import('@/features/support/SupportView.vue') },
  { path: '/support/new', name: 'ticket.new', meta: { crumb: 'tickets.new' }, component: () => import('@/features/support/NewTicketView.vue') },
  { path: '/support/tickets/:id', name: 'ticket', meta: { crumb: 'tickets.title' }, component: () => import('@/features/support/TicketDetailView.vue'), props: true },
  { path: '/support/help/:slug', name: 'article', meta: { crumb: 'kb.title' }, component: () => import('@/features/support/ArticleView.vue'), props: true },
  { path: '/notifications', name: 'notifications', meta: { crumb: 'notifications.title' }, component: () => import('@/features/notifications/NotificationsView.vue') },

  { path: '/onboarding', name: 'onboarding', component: () => import('@/features/onboarding/OnboardingView.vue'), meta: { layout: 'onboarding' } },
  { path: '/signup', name: 'signup', component: () => import('@/features/auth/SignUpView.vue'), meta: { public: true, guestOnly: true, layout: 'auth' } },
  { path: '/login', name: 'login', component: () => import('@/features/auth/LoginView.vue'), meta: { public: true, guestOnly: true, layout: 'auth' } },
  { path: '/forgot-password', name: 'forgot-password', component: () => import('@/features/auth/ForgotPasswordView.vue'), meta: { public: true, guestOnly: true, layout: 'auth' } },
  { path: '/reset-password', name: 'reset-password', component: () => import('@/features/auth/ResetPasswordView.vue'), meta: { public: true, layout: 'auth' } },
  { path: '/verify-email', name: 'verify-email', component: () => import('@/features/auth/VerifyEmailView.vue'), meta: { public: true, layout: 'auth' } },
  { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('@/views/NotFoundView.vue'), meta: { public: true } },
]

export function createAppRouter() {
  const router = createRouter({ history: createWebHistory(import.meta.env.BASE_URL), routes })

  // UX only: the backend authorises every request; this just sends signed-out visitors to the login page.
  router.beforeEach(async (to) => {
    await loadSession()
    if (!to.meta.public && !currentUser.value) {
      return { name: 'login', query: to.fullPath === '/' ? {} : { redirect: to.fullPath } }
    }
    if (to.meta.guestOnly && currentUser.value) {
      return { name: 'home' }
    }
    // Until onboarding is complete the backend refuses the platform anyway; send the user to their next step.
    if (currentUser.value && !to.meta.public && to.name !== 'onboarding') {
      const progress = await loadOnboarding(currentUser.value.id).catch(() => null)
      if (progress?.status === 'in_progress') {
        return { name: 'onboarding' }
      }
    }
    return true
  })

  return router
}

export default createAppRouter()
