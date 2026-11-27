<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { api, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'

/** Phase 1 start page: proves the portal reaches /api/v1. Replaced by the dashboard in later phases. */
type State =
  | { kind: 'loading' }
  | { kind: 'ready'; name: string; version: string }
  | { kind: 'error'; problem: ApiProblem }

const state = ref<State>({ kind: 'loading' })

async function load(): Promise<void> {
  state.value = { kind: 'loading' }
  try {
    const { data } = await unwrap(api.GET('/'))
    state.value = { kind: 'ready', name: data.name, version: data.version }
  } catch (error) {
    if (!(error instanceof ApiProblem)) throw error
    state.value = { kind: 'error', problem: error }
  }
}

onMounted(load)
</script>

<template>
  <section aria-labelledby="home-title" class="space-y-4">
    <h1 id="home-title" class="text-2xl font-semibold">Customer Portal</h1>

    <p v-if="state.kind === 'loading'" class="text-muted" aria-live="polite">
      Connecting to the API…
    </p>

    <p v-else-if="state.kind === 'ready'" data-test="api-status">
      Connected to {{ state.name }} API {{ state.version }}.
    </p>

    <div v-else class="space-y-2" role="alert" data-test="api-error">
      <p class="text-red-800">{{ state.problem.title }}</p>
      <button type="button" class="rounded bg-primary px-3 py-1.5 text-sm text-white" @click="load">
        Try again
      </button>
    </div>
  </section>
</template>
