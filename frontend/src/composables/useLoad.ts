import { onMounted, ref, type Ref } from 'vue'

import { ApiProblem } from '@/api/problem'

/** Loads data for a view with explicit loading / error states; `reload()` refetches without clearing what is shown. */
export function useLoad<T>(loader: () => Promise<T>, options: { immediate?: boolean } = {}) {
  const data = ref<T | null>(null) as Ref<T | null>
  const loading = ref(true)
  const error = ref<ApiProblem | null>(null)

  async function reload(): Promise<void> {
    loading.value = data.value === null
    try {
      data.value = await loader()
      error.value = null
    } catch (e) {
      error.value = e instanceof ApiProblem ? e : ApiProblem.network(e)
    } finally {
      loading.value = false
    }
  }

  if (options.immediate !== false) onMounted(reload)

  return { data, loading, error, reload }
}
