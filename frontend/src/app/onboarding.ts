import { ref } from 'vue'

import { api, unwrap } from '@/api/client'

/** The signed-in user's onboarding progress (Phase 14A v2). The server decides every status; this only shows it. */
export type StepKey = 'verify_email' | 'account_type' | 'profile' | 'billing' | 'payment'
export type StepStatus =
  'complete' | 'current' | 'waiting' | 'action_required' | 'rejected' | 'upcoming'

export interface Onboarding {
  status: 'complete' | 'in_progress'
  next: StepKey | null
  steps: { key: StepKey; status: StepStatus; reason: string | null }[]
  user: {
    id: string
    name: string
    email: string
    email_verified: boolean
    phone: string | null
    locale: string
    timezone: string
  }
  customer: {
    id: string
    type: 'company' | 'individual'
    name: string
    legal_name: string | null
    phone: string | null
    country_code: string | null
    status: string
  } | null
  billing: {
    payment_model: string | null
    postpaid_status: string | null
    postpaid_reason: string | null
    ready_for_service: boolean
    reason: string | null
  } | null
  settings: {
    phone_required: boolean
    payment_models: string[]
    tickets_during_onboarding: boolean
  }
}

export interface BillingCountry {
  code: string
  name: string
  subdivisions: { code: string; name: string }[]
  subdivision_required: boolean
  tax_id_required_for_business: boolean
  tax_id_types: { type: string; label: string; format: string; example: string }[]
}

export interface BillingOptions {
  countries: BillingCountry[]
  currencies: string[]
  payment_models: string[]
}

export const onboarding = ref<Onboarding | null>(null)
let checkedFor: string | null = null

/** Loads progress; `force` asks the server again (it also refreshes billing's answer, at most every few seconds). */
export async function loadOnboarding(userId: string, force = false): Promise<Onboarding> {
  if (!force && onboarding.value && checkedFor === userId) {
    return onboarding.value
  }
  const { data } = await unwrap(api.GET('/onboarding'))
  checkedFor = userId
  onboarding.value = data as unknown as Onboarding
  return onboarding.value
}

/** Runs a step; the answer is the new progress. */
export async function submitStep(
  path:
    | '/onboarding/account-type'
    | '/onboarding/profile'
    | '/onboarding/billing'
    | '/onboarding/payment-model',
  body: object,
): Promise<Onboarding> {
  const request =
    path === '/onboarding/profile'
      ? api.PUT(path, { body: body as never })
      : api.POST(path, { body: body as never })
  const { data } = await unwrap(request)
  onboarding.value = data as unknown as Onboarding
  return onboarding.value
}

export async function billingOptions(): Promise<BillingOptions> {
  const { data } = await unwrap(api.GET('/onboarding/billing-options'))
  return data as unknown as BillingOptions
}

export async function topUpLink(amount: string): Promise<string> {
  const { data } = await unwrap(api.POST('/onboarding/top-up', { body: { amount } as never }))
  return (data as unknown as { url: string }).url
}

export function resetOnboarding(): void {
  onboarding.value = null
  checkedFor = null
}
