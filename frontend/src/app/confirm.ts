import { ref } from 'vue'

import { ApiProblem } from '@/api/problem'

/**
 * Sensitive actions (API keys, webhook secrets, turning off two-step verification) need the user to confirm it is
 * them. When the server answers `confirmation_required`, the dialog asks for the password (or a code) and the action
 * is retried once.
 */
export const confirmOpen = ref(false)
let pending: ((confirmed: boolean) => void) | null = null

export function settleConfirmation(confirmed: boolean): void {
  confirmOpen.value = false
  pending?.(confirmed)
  pending = null
}

function askConfirmation(): Promise<boolean> {
  confirmOpen.value = true
  return new Promise((resolve) => (pending = resolve))
}

export async function withConfirmation<T>(action: () => Promise<T>): Promise<T | null> {
  try {
    return await action()
  } catch (error) {
    if (!(error instanceof ApiProblem) || error.code !== 'confirmation_required') throw error
    if (!(await askConfirmation())) return null
    return action()
  }
}
