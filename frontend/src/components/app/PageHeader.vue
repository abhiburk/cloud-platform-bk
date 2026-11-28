<script setup lang="ts">
/** Title row of every page: title, optional description, actions on the right (DigitalOcean-style). */
defineProps<{ title: string; description?: string }>()
</script>

<template>
  <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
      <slot name="before" />
      <h1 class="truncate text-2xl font-semibold tracking-tight">{{ title }}</h1>
      <p v-if="description" class="mt-1 text-sm text-muted-foreground">{{ description }}</p>
    </div>
    <div class="flex shrink-0 items-center gap-2"><slot /></div>
  </div>
</template>
