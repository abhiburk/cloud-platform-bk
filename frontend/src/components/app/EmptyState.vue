<script setup lang="ts">
import type { Component } from 'vue'

/** What to show when a list is empty: what it is and the next step. */
defineProps<{ title: string; text?: string; icon?: Component }>()
</script>

<template>
  <div class="flex flex-col items-center justify-center rounded-lg border border-dashed bg-card px-6 py-14 text-center">
    <component :is="icon" v-if="icon" class="mb-3 size-10 text-primary" aria-hidden="true" />
    <p class="font-medium">{{ title }}</p>
    <p v-if="text" class="mt-1 max-w-md text-sm text-muted-foreground">{{ text }}</p>
    <div class="mt-5"><slot /></div>
  </div>
</template>
