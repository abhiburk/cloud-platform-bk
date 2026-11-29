import { api, ensureCsrfCookie, unwrap } from '@/api/client'

/** Ticket requests send multipart form data (attachments); everything else is plain JSON. */
export interface TicketSummary { id: string; number: number; subject: string; status: string; priority: string; category: string | null; last_activity_at: string; created_at: string }
export interface TicketMessage { id: string; author: string; from_support: boolean; body: string; created_at: string; attachments: { id: string; filename: string; size: number; mime: string }[] }
export interface TicketDetail extends TicketSummary {
  can_reopen: boolean
  messages: TicketMessage[]
  history: { kind: string; from: string | null; to: string | null; at: string }[]
  resources: { id: string; name: string; type: string }[]
}

export function formData(fields: Record<string, string | string[] | null | undefined>, files: File[]): FormData {
  const data = new FormData()
  for (const [key, value] of Object.entries(fields)) {
    if (Array.isArray(value)) value.forEach((v) => data.append(`${key}[]`, v))
    else if (value) data.append(key, value)
  }
  files.forEach((file) => data.append('attachments[]', file))
  return data
}

export async function openTicket(customer: string, fields: Record<string, string | string[] | null>, files: File[]): Promise<TicketSummary> {
  await ensureCsrfCookie()
  const result = await unwrap(api.POST('/customers/{customer}/tickets', { params: { path: { customer } }, body: formData(fields, files) as never, bodySerializer: (b: unknown) => b as FormData }))
  return result.data as unknown as TicketSummary
}

export async function replyToTicket(ticket: string, body: string, files: File[]): Promise<void> {
  await ensureCsrfCookie()
  await unwrap(api.POST('/tickets/{ticket}/replies', { params: { path: { ticket } }, body: formData({ body }, files) as never, bodySerializer: (b: unknown) => b as FormData }))
}
