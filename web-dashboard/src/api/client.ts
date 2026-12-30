export type ApiErrorResponse = {
  error: {
    code: string
    message: string
    details?: Record<string, string[]>
    request_id?: string
  }
}

export type ApiSuccess<T> = {
  data: T
  meta: {
    request_id: string
    demo_mode: boolean
  }
}

const apiBaseUrl = import.meta.env.VITE_API_BASE_URL ?? 'http://127.0.0.1:8000/api/v1'
const apiOrigin = apiBaseUrl.replace(/\/api\/v1\/?$/, '')

function readCookie(name: string): string | null {
  const prefix = `${name}=`
  const parts = document.cookie.split(';')
  for (const part of parts) {
    const trimmed = part.trim()
    if (trimmed.startsWith(prefix)) {
      return decodeURIComponent(trimmed.slice(prefix.length))
    }
  }
  return null
}

export async function ensureCsrfCookie(): Promise<void> {
  await fetch(`${apiOrigin}/sanctum/csrf-cookie`, {
    method: 'GET',
    credentials: 'include',
    headers: {
      Accept: 'application/json',
    },
  })
}

export async function apiRequest<T>(path: string, init: RequestInit = {}): Promise<ApiSuccess<T>> {
  const method = (init.method ?? 'GET').toUpperCase()
  if (method !== 'GET' && method !== 'HEAD') {
    await ensureCsrfCookie()
  }

  const headers = new Headers(init.headers)
  headers.set('Accept', 'application/json')
  if (init.body && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json')
  }

  const xsrf = readCookie('XSRF-TOKEN')
  if (xsrf) {
    headers.set('X-XSRF-TOKEN', xsrf)
  }

  const response = await fetch(`${apiBaseUrl}${path}`, {
    ...init,
    credentials: 'include',
    headers,
  })

  const payload = (await response.json()) as ApiSuccess<T> | ApiErrorResponse

  if (!response.ok) {
    const message = 'error' in payload ? payload.error.message : 'La requête a échoué.'
    throw new Error(message)
  }

  return payload as ApiSuccess<T>
}

export { apiBaseUrl, apiOrigin }
