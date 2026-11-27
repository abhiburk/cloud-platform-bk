<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { ApiProblem } from '@/api/problem'
import { reportError } from '@/app/errors'
import { signIn } from '@/app/session'

const router = useRouter()
const route = useRoute()

const email = ref('')
const password = ref('')
const submitting = ref(false)
const problem = ref<ApiProblem | null>(null)

async function submit(): Promise<void> {
  submitting.value = true
  problem.value = null
  try {
    await signIn(email.value, password.value)
    const target =
      typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/')
        ? route.query.redirect
        : '/'
    await router.push(target)
  } catch (error) {
    if (error instanceof ApiProblem && (error.status === 422 || error.status === 429)) {
      problem.value = error
    } else {
      reportError(error)
    }
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <form class="space-y-4" novalidate @submit.prevent="submit">
    <h1 class="text-xl font-semibold">Sign in</h1>

    <p
      v-if="problem"
      role="alert"
      class="rounded bg-red-50 px-3 py-2 text-sm text-red-900"
      data-test="login-error"
    >
      {{ problem.fieldErrors('email')[0] ?? problem.title }}
    </p>

    <div class="space-y-1">
      <label for="email" class="block text-sm font-medium">Email</label>
      <input
        id="email"
        v-model="email"
        type="email"
        autocomplete="username"
        required
        class="w-full rounded border border-line px-3 py-2"
      />
    </div>

    <div class="space-y-1">
      <label for="password" class="block text-sm font-medium">Password</label>
      <input
        id="password"
        v-model="password"
        type="password"
        autocomplete="current-password"
        required
        class="w-full rounded border border-line px-3 py-2"
      />
    </div>

    <button
      type="submit"
      :disabled="submitting"
      class="w-full rounded bg-primary px-3 py-2 font-medium text-white disabled:opacity-60"
    >
      {{ submitting ? 'Signing in…' : 'Sign in' }}
    </button>
  </form>
</template>
