<script setup lang="ts">
import { AlertTriangle } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import type { ApiProblem } from '@/api/problem'
import { Button } from '@/components/ui/button'

/** A page or section that could not load: the problem's title and detail, the request id to quote to support. */
defineProps<{ problem: ApiProblem }>()
defineEmits<{ retry: [] }>()
const { t } = useI18n()
</script>

<template>
  <div role="alert" class="flex flex-col items-center rounded-lg border bg-card px-6 py-12 text-center">
    <AlertTriangle class="mb-3 size-8 text-destructive" aria-hidden="true" />
    <p class="font-medium">{{ problem.title }}</p>
    <p v-if="problem.detail" class="mt-1 text-sm text-muted-foreground">{{ problem.detail }}</p>
    <p v-if="problem.requestId" class="mt-2 font-mono text-xs text-muted-foreground">{{ t('common.requestId', { id: problem.requestId }) }}</p>
    <Button variant="outline" class="mt-5" @click="$emit('retry')">{{ t('common.retry') }}</Button>
  </div>
</template>
