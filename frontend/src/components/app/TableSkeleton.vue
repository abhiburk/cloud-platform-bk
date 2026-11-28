<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton'

/** Loading placeholder shaped like a table, instead of a spinner. */
withDefaults(defineProps<{ rows?: number }>(), { rows: 4 })
</script>

<template>
  <div class="space-y-3 rounded-lg border bg-card p-4" aria-busy="true">
    <Skeleton v-for="n in rows" :key="n" class="h-8 w-full" />
  </div>
</template>
