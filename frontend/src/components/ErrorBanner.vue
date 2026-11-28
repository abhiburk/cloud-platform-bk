<script setup lang="ts">
import { AlertTriangle, X } from '@lucide/vue'

import { clearError, lastError } from '@/app/errors'

/** Errors no view handled itself: title, detail, and the request id to quote to support. */
</script>

<template>
  <div v-if="lastError" role="alert" class="mx-4 mb-4 flex items-start gap-3 rounded-lg border border-destructive/30 px-4 py-3 text-sm text-destructive">
    <AlertTriangle class="mt-0.5 size-4 shrink-0 text-destructive" aria-hidden="true" />
    <div class="flex-1">
      <p class="font-medium">{{ lastError.title }}</p>
      <p v-if="lastError.detail" class="text-muted-foreground">{{ lastError.detail }}</p>
      <p v-if="lastError.requestId" class="mt-1 text-xs text-muted-foreground">Reference: <code>{{ lastError.requestId }}</code></p>
    </div>
    <button type="button" class="rounded p-1 hover:bg-destructive/10" aria-label="Dismiss" @click="clearError"><X class="size-4" /></button>
  </div>
</template>
