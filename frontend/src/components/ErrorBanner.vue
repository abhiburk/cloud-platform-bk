<script setup lang="ts">
import { clearError, lastError } from '@/app/errors'
</script>

<template>
  <div
    v-if="lastError"
    role="alert"
    class="flex items-start justify-between gap-4 border-b border-red-200 bg-red-50 px-6 py-3 text-sm text-red-900"
  >
    <div>
      <p class="font-medium">{{ lastError.title }}</p>
      <p v-if="lastError.detail">{{ lastError.detail }}</p>
      <p v-if="lastError.requestId" class="mt-1 text-xs text-red-700">
        Reference: <code>{{ lastError.requestId }}</code>
      </p>
    </div>
    <button type="button" class="rounded px-2 py-1 hover:bg-red-100" @click="clearError">
      Dismiss
    </button>
  </div>
</template>
