<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import { api, unwrap } from '@/api/client'
import ErrorState from '@/components/app/ErrorState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Card, CardContent } from '@/components/ui/card'
import { useLoad } from '@/composables/useLoad'
import { formatDateTime } from '@/lib/format'

/** A help article. Its HTML is sanitised by the server (allow-list) before it is ever sent. */
const props = defineProps<{ slug: string }>()
const { t } = useI18n()
const { data, loading, error, reload } = useLoad(async () => (await unwrap(api.GET('/kb/articles/{slug}', { params: { path: { slug: props.slug } } }))).data)
</script>

<template>
  <TableSkeleton v-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <template v-else-if="data">
    <PageHeader :title="data.title" :description="t('kb.updated', { date: formatDateTime(data.updated_at) })" />
    <Card class="max-w-3xl">
      <CardContent class="pt-6">
        <!-- eslint-disable-next-line vue/no-v-html -- sanitised server-side with an allow-list (no script, style or handlers) -->
        <div class="kb-article text-sm leading-relaxed" data-test="article-body" v-html="data.body" />
      </CardContent>
    </Card>
    <RouterLink to="/support?tab=help" class="text-primary text-sm hover:underline">{{ t('kb.back') }}</RouterLink>
  </template>
</template>

<style scoped>
.kb-article :deep(h2) { font-size: 1.125rem; font-weight: 600; margin: 1rem 0 0.5rem; }
.kb-article :deep(h3) { font-weight: 600; margin: 0.75rem 0 0.25rem; }
.kb-article :deep(p) { margin: 0.5rem 0; }
.kb-article :deep(ul) { list-style: disc; padding-left: 1.25rem; }
.kb-article :deep(ol) { list-style: decimal; padding-left: 1.25rem; }
.kb-article :deep(a) { text-decoration: underline; text-underline-offset: 4px; }
.kb-article :deep(pre) { background: var(--muted); padding: 0.75rem; border-radius: var(--radius); overflow-x: auto; }
.kb-article :deep(blockquote) { border-left: 3px solid var(--border); padding-left: 0.75rem; color: var(--muted-foreground); }
</style>
