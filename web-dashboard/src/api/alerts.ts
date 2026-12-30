import { apiRequest } from './client'

export type AlertListItem = {
  id: string
  zone_id: string | null
  zone_code: string | null
  alert_type: string
  rule_code: string
  status: string
  episode_state: string
  observation_state: string
  sample_size: number | null
  distinct_subscribers: number | null
  abnormal_ratio: number | null
  config_version: string | null
  engine_version: string
  window_started_at: string | null
  last_observed_at: string | null
  ended_at: string | null
  is_simulated: boolean
  simulation_label: string | null
  zone_limit: string
  zone_limit_label: string
  disclaimer: string
}

export type AlertEvidence = {
  id: string
  evidence_type: string
  payload: Record<string, unknown>
}

export type AlertObservation = {
  observed_at: string | null
  sample_size: number | null
  distinct_subscribers: number | null
  abnormal_ratio: number | null
  candidate: boolean
}

export type AlertComment = {
  id: string
  body: string
  created_at: string | null
}

export type AlertEvent = {
  event_type: string
  from_status: string | null
  to_status: string | null
  created_at: string | null
}

export type AlertDetail = AlertListItem & {
  reasons: string[]
  exclusions: string[] | Record<string, number>
  source_contribution: Record<string, unknown> | null
  evidence: AlertEvidence[]
  observations: AlertObservation[]
  comments: AlertComment[]
  events: AlertEvent[]
}

export function fetchOperatorAlerts(status = '') {
  const query = status.trim() === '' ? '' : `?status=${encodeURIComponent(status.trim())}`
  return apiRequest<AlertListItem[]>(`/operator/alerts${query}`)
}

export function fetchOperatorAlert(id: string) {
  return apiRequest<AlertDetail>(`/operator/alerts/${id}`)
}

export function confirmOperatorAlert(id: string, comment?: string) {
  return apiRequest<AlertDetail>(`/operator/alerts/${id}/confirm`, {
    method: 'POST',
    body: JSON.stringify(comment && comment.trim() !== '' ? { comment: comment.trim() } : {}),
  })
}

export function rejectOperatorAlert(id: string, reason: string, comment?: string) {
  return apiRequest<AlertDetail>(`/operator/alerts/${id}/reject`, {
    method: 'POST',
    body: JSON.stringify({
      reason: reason.trim(),
      ...(comment && comment.trim() !== '' ? { comment: comment.trim() } : {}),
    }),
  })
}
