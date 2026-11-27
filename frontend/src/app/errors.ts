import { ref } from 'vue'

import { ApiProblem } from '@/api/problem'

/**
 * Central error reporting. Unexpected errors (Vue render errors, unhandled promise rejections) and API
 * problems that a view does not handle itself end up here and are shown in the app's error banner.
 */
export interface ReportedError {
  title: string
  detail: string | null
  requestId: string | null
}

export const lastError = ref<ReportedError | null>(null)

export function reportError(error: unknown): void {
  if (error instanceof ApiProblem) {
    lastError.value = { title: error.title, detail: error.detail, requestId: error.requestId }
  } else {
    lastError.value = {
      title: 'Something went wrong',
      detail: 'Please try again.',
      requestId: null,
    }
  }

  // Keep the original for developers; never shown to users.
  console.error(error)
}

export function clearError(): void {
  lastError.value = null
}
