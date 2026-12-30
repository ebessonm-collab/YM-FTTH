import { apiRequest } from '../api/client'

export type AuthUser = {
  id: number
  name: string
  email: string
  account_kind: string
  status: string
  email_verified: boolean
  roles: string[]
  permissions: string[]
  is_simulated: boolean
  simulation_label: string | null
}

type LoginResponse = {
  user: AuthUser
  auth_mode: 'cookie' | 'token'
  token?: string
}

let currentUser: AuthUser | null = null
let pendingMe: Promise<AuthUser | null> | null = null

export function getCurrentUser(): AuthUser | null {
  return currentUser
}

export function isAuthenticated(): boolean {
  return currentUser !== null
}

export async function fetchMe(): Promise<AuthUser | null> {
  if (pendingMe) {
    return pendingMe
  }

  pendingMe = (async () => {
    try {
      const payload = await apiRequest<AuthUser>('/auth/me')
      currentUser = payload.data
      return currentUser
    } catch {
      currentUser = null
      return null
    } finally {
      pendingMe = null
    }
  })()

  return pendingMe
}

export async function login(email: string, password: string): Promise<AuthUser> {
  const payload = await apiRequest<LoginResponse>('/auth/login', {
    method: 'POST',
    body: JSON.stringify({
      email,
      password,
      client: 'dashboard',
    }),
  })

  if (payload.data.token || payload.data.auth_mode !== 'cookie') {
    throw new Error('Le dashboard doit utiliser une session cookie, sans jeton stocké.')
  }

  if (typeof localStorage !== 'undefined') {
    localStorage.removeItem('token')
    localStorage.removeItem('auth_token')
  }

  currentUser = payload.data.user
  return currentUser
}

export async function logout(): Promise<void> {
  try {
    await apiRequest('/auth/logout', { method: 'POST' })
  } finally {
    currentUser = null
  }
}

export function clearSession(): void {
  currentUser = null
}
