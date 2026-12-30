import { apiRequest, type ApiSuccess } from './client'

export type HealthData = {
  status: string
  service: string
  version: string
  database: string
  postgis: string
}

export type HealthResponse = ApiSuccess<HealthData>

export async function fetchHealth(): Promise<HealthResponse> {
  return apiRequest<HealthData>('/health')
}
