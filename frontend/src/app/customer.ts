import { computed, ref, watch } from 'vue'

import { api, unwrap } from '@/api/client'
import type { Customer } from '@/api/types'

import { currentUser } from './session'

/**
 * The customer the user is working for (users can belong to several, resellers see their customers' accounts).
 * Display only: the backend checks every request against the user's real memberships.
 */
const STORAGE_KEY = 'portal-customer'

export const customers = ref<Customer[]>([])
export const currentCustomerId = ref<string | null>(localStorage.getItem(STORAGE_KEY))
export const currentCustomer = computed(() => customers.value.find((c) => c.id === currentCustomerId.value) ?? null)

watch(currentCustomerId, (id) => (id ? localStorage.setItem(STORAGE_KEY, id) : localStorage.removeItem(STORAGE_KEY)))

export async function loadCustomers(): Promise<void> {
  const { data } = await unwrap(api.GET('/customers'))
  customers.value = data
  if (!customers.value.some((c) => c.id === currentCustomerId.value)) {
    currentCustomerId.value = customers.value[0]?.id ?? null
  }
}

/** Permissions the user has in the current customer: direct membership, or via the customer's reseller. */
export const permissions = computed<Set<string>>(() => {
  const user = currentUser.value
  const customer = currentCustomer.value
  if (!user || !customer) return new Set()
  const direct = user.memberships.find((m) => m.customer_id === customer.id)?.permissions ?? []
  const viaReseller = user.reseller_memberships.find((m) => m.reseller_id === customer.reseller_id)?.permissions ?? []
  return new Set([...direct, ...viaReseller])
})

export function can(permission: string): boolean {
  return permissions.value.has(permission)
}
