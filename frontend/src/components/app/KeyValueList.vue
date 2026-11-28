<script setup lang="ts">
/** Label/value pairs for detail panes. */
defineProps<{ items: { label: string; value: string | number | null | undefined }[] }>()
</script>

<template>
  <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
    <div v-for="item in items" :key="item.label" class="min-w-0">
      <dt class="text-xs font-medium tracking-wide text-muted-foreground uppercase">{{ item.label }}</dt>
      <dd class="mt-1 truncate text-sm tabular-nums">{{ item.value ?? '—' }}</dd>
    </div>
  </dl>
</template>
