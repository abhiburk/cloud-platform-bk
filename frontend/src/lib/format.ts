import { currentUser } from '@/app/session'

/** Dates in the user's own time zone (profile setting), falling back to the browser's. */
export function formatDateTime(iso: string | null | undefined): string {
  if (!iso) return '—'
  return new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: currentUser.value?.timezone || undefined,
  }).format(new Date(iso))
}

export function formatMemory(mb: number | null | undefined): string {
  if (mb == null) return '—'
  return mb >= 1024 ? `${Number((mb / 1024).toFixed(1))} GB` : `${mb} MB`
}

export function formatGb(gb: number | null | undefined): string {
  return gb == null ? '—' : `${gb} GB`
}

/** A calendar date (YYYY-MM-DD from the API) in the user's locale, without shifting it through time zones. */
export function formatDate(day: string | null | undefined): string {
  if (!day) return '—'
  const [y, m, d] = day.slice(0, 10).split('-').map(Number)
  return y && m && d ? new Date(Date.UTC(y, m - 1, d)).toLocaleDateString(undefined, { timeZone: 'UTC', dateStyle: 'medium' }) : day
}
