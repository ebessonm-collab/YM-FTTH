import { apiRequest } from './client'

export type OperatorReport = {
  id: string
  category: string
  qualified_category: string | null
  description: string
  status: string
  subscriber_status_label: string
  priority: string
  zone_id: string | null
  zone_assignment: string
  disclaimer: string
  comments?: Array<{ id: string; body: string; is_internal: boolean }>
  history?: Array<{ event_type: string; from_status: string | null; to_status: string | null }>
  diagnosis_snapshot?: Record<string, unknown> | null
}

export type OperatorTest = {
  id: string
  zone_id: string | null
  created_at: string | null
  status: string
  conclusion_code: string | null
  confidence: number | null
  packet_loss_label: string
}

export function fetchOperatorReports(unassigned = false) {
  const query = unassigned ? '?zone_assignment=non_affecte' : ''
  return apiRequest<OperatorReport[]>(`/operator/reports${query}`)
}

export function fetchReport(id: string) {
  return apiRequest<OperatorReport>(`/reports/${id}`)
}

export function qualifyReport(
  id: string,
  payload: {
    status?: string
    qualified_category?: string
    priority?: string
    internal_comment?: string
    request_info?: string
  },
) {
  return apiRequest<OperatorReport>(`/operator/reports/${id}`, {
    method: 'PATCH',
    body: JSON.stringify(payload),
  })
}

export function assignReportZone(id: string, zoneId: string) {
  return apiRequest<OperatorReport>(`/operator/reports/${id}/assign-zone`, {
    method: 'POST',
    body: JSON.stringify({ zone_id: zoneId }),
  })
}

export function fetchOperatorTests() {
  return apiRequest<OperatorTest[]>('/operator/tests')
}
