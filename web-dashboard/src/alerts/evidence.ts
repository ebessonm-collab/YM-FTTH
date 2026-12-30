import type { AlertEvidence, AlertEvent, AlertObservation } from '../api/alerts'
import { eventLabel, formatAbidjanDate, statusLabel } from './labels'

export type EvidenceSelection =
  | { status: 'selected'; evidence: AlertEvidence }
  | { status: 'empty' }
  | { status: 'undated' }
  | { status: 'unmatched' }

function parseInstant(value: unknown): number | null {
  if (typeof value !== 'string' || value.trim() === '') {
    return null
  }
  const timestamp = Date.parse(value)
  return Number.isNaN(timestamp) ? null : timestamp
}

export function latestObservationAt(
  observations: AlertObservation[],
  lastObservedAt: string | null,
): string | null {
  let latest: { raw: string; timestamp: number } | null = null

  for (const observation of observations) {
    const timestamp = parseInstant(observation.observed_at)
    if (timestamp === null || observation.observed_at === null) {
      continue
    }
    if (latest === null || timestamp > latest.timestamp) {
      latest = { raw: observation.observed_at, timestamp }
    }
  }

  if (latest !== null) {
    return latest.raw
  }

  return parseInstant(lastObservedAt) === null ? null : lastObservedAt
}

export function selectEvidenceForLatestObservation(
  evidence: AlertEvidence[],
  observations: AlertObservation[],
  lastObservedAt: string | null,
): EvidenceSelection {
  if (evidence.length === 0) {
    return { status: 'empty' }
  }

  const dated = evidence.filter((item) => parseInstant(item.payload.window_ended_at) !== null)
  if (dated.length === 0) {
    return { status: 'undated' }
  }

  const latestAt = latestObservationAt(observations, lastObservedAt)
  const latestTimestamp = parseInstant(latestAt)
  if (latestTimestamp === null) {
    return { status: 'undated' }
  }

  const match = dated.find((item) => parseInstant(item.payload.window_ended_at) === latestTimestamp)
  if (!match) {
    return { status: 'unmatched' }
  }

  return { status: 'selected', evidence: match }
}

export function evidenceEmptyMessage(selection: EvidenceSelection): string {
  if (selection.status === 'undated') {
    return 'Aucune preuve agrégée datée exploitable.'
  }
  if (selection.status === 'unmatched') {
    return 'Aucune preuve agrégée pour l’observation la plus récente.'
  }
  return 'Aucune preuve agrégée.'
}

export function formatEventLine(event: AlertEvent): string {
  const label = eventLabel(event.event_type)
  const date = formatAbidjanDate(event.created_at)
  const from = event.from_status
  const to = event.to_status

  if (from && to && from !== to) {
    return `${label} — ${date} — ${statusLabel(from)} → ${statusLabel(to)}`
  }

  return `${label} — ${date}`
}
