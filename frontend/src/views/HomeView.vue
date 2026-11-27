<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { api, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import type { Customer } from '@/api/types'
import { currentUser } from '@/app/session'

/** Start page: the customers the user can access. Replaced by the dashboard in later phases. */
type State =
  | { kind: 'loading' }
  | { kind: 'ready'; customers: Customer[] }
  | { kind: 'error'; problem: ApiProblem }

const state = ref<State>({ kind: 'loading' })

async function load(): Promise<void> {
  state.value = { kind: 'loading' }
  try {
    const { data } = await unwrap(api.GET('/customers'))
    state.value = { kind: 'ready', customers: data }
  } catch (error) {
    if (!(error instanceof ApiProblem)) throw error
    state.value = { kind: 'error', problem: error }
  }
}

onMounted(load)
</script>

<template>
  <section aria-labelledby="home-title" class="space-y-4">
    <h1 id="home-title" class="text-2xl font-semibold">Welcome, {{ currentUser?.name }}</h1>

    <p v-if="state.kind === 'loading'" class="text-muted" aria-live="polite">
      Loading your customers…
    </p>

    <div v-else-if="state.kind === 'ready'">
      <p v-if="state.customers.length === 0" class="text-muted" data-test="no-customers">
        You do not have access to any customer yet. Ask your provider to add you.
      </p>
      <ul
        v-else
        class="divide-y divide-line rounded border border-line bg-white"
        data-test="customers"
      >
        <li v-for="customer in state.customers" :key="customer.id" class="px-4 py-3">
          {{ customer.name }}
        </li>
      </ul>
    </div>

    <div v-else class="space-y-2" role="alert" data-test="api-error">
      <p class="text-red-800">{{ state.problem.title }}</p>
      <button type="button" class="rounded bg-primary px-3 py-1.5 text-sm text-white" @click="load">
        Try again
      </button>
    </div>
  </section>
</template>
