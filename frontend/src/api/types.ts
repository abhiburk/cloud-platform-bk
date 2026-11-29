import type { components } from './schema'

/**
 * Named API payload types, generated from the backend OpenAPI document. A few fields are typed more precisely here
 * where the generator infers them loosely (lists of strings, membership shapes); the backend contract is the same.
 */
type Schemas = components['schemas']

export interface MembershipInfo {
  customer_id: string
  roles: string[]
  permissions: string[]
}
export interface ResellerMembershipInfo {
  reseller_id: string
  roles: string[]
  permissions: string[]
}
export type Me = Omit<Schemas['MeResource'], 'memberships' | 'reseller_memberships'> & {
  memberships: MembershipInfo[]
  reseller_memberships: ResellerMembershipInfo[]
}
export type Customer = Schemas['CustomerResource']
export type Contact = Schemas['ContactResource']
export type Location = Schemas['LocationResource']
export type Offering = Schemas['OfferingResource']
export type OfferingCategory = Schemas['OfferingCategory']
export type ResourceState = Schemas['ResourceResource']['state']
export type ResourceType = Schemas['ResourceResource']['type']
export type CloudResource = Omit<Schemas['ResourceResource'], 'details' | 'actions'> & {
  details: Record<string, string | number | boolean | null>
  actions: string[]
}
export interface ResourceEvent {
  id: string
  kind: string
  from_state: string | null
  to_state: string | null
  actor: string | null
  message: string | null
  operation_id: string | null
  at: string
}
export interface Schedule {
  id: string
  object: 'schedule'
  action: string
  cron: string
  timezone: string
  enabled: boolean
  next_run_at: string | null
  last_run_at: string | null
  last_status: string | null
  last_message: string | null
}
export type Instance = Omit<Schemas['InstanceResource'], 'actions' | 'cpu_cores' | 'memory_mb' | 'ip_addresses'> & {
  cpu_cores: number | null
  memory_mb: number | null
  ip_addresses: string | null
  actions: string[]
}
export type OperationState = Schemas['OperationResource']['state']
export interface HistoryEntry {
  state?: string
  status?: string
  message: string | null
  at: string
}
export type Operation = Omit<Schemas['OperationResource'], 'history'> & { history: HistoryEntry[] }
export type OperationSummary = Schemas['OperationSummaryResource']
export type OrderStatus = Schemas['OrderResource']['status']
export type Order = Omit<Schemas['OrderResource'], 'history'> & { history: HistoryEntry[] }
export interface Image {
  id: string
  name: string
  os_family: string
}
export interface ComputeSize {
  offering_id: string
  name: string
  cpu_cores: number | null
  memory_mb: number | null
}
