export type HealthData = {
  status: string
  service: string
  version: string
  database: string
  postgis: string
}

export type HealthResponse = {
  data: HealthData
  meta: {
    request_id: string
    demo_mode: boolean
  }
}

export type ApiErrorResponse = {
  error: {
    code: string
    message: string
    request_id?: string
  }
}

const apiBaseUrl = import.meta.env.VITE_API_BASE_URL ?? 'http://127.0.0.1:8000/api/v1'

export async function fetchHealth(): Promise<HealthResponse> {
  const response = await fetch(`${apiBaseUrl}/health`, {
    headers: {
      Accept: 'application/json',
    },
  })

  const payload = (await response.json()) as HealthResponse | ApiErrorResponse

  if (!response.ok) {
    const message =
      'error' in payload ? payload.error.message : 'Impossible de joindre l’API de socle.'
    throw new Error(message)
  }

  return payload as HealthResponse
}
