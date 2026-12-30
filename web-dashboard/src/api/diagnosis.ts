import { apiRequest } from './client'

export type DiagnosisHypothesis = {
  code: string
  label: string
  confidence: number
}

export type DiagnosisLimitation = {
  code: string
  label: string
}

export type DiagnosisRecommendation = {
  code: string
  body: string
}

export type DiagnosisData = {
  test_session_id: string
  diagnostic_status: string
  conclusion_code: string
  conclusion_label: string
  confidence: number
  packet_loss_available: boolean
  packet_loss_label: string
  hypotheses: DiagnosisHypothesis[]
  limitations: DiagnosisLimitation[]
  recommendations: DiagnosisRecommendation[]
  disclaimer: string
  engine_version: string
  ruleset_version: string
}

export function fetchDiagnosis(sessionId: string) {
  return apiRequest<DiagnosisData>(`/tests/${sessionId}/diagnosis`)
}
