import type { AuthUser } from './session'

export function canReadAlerts(user: AuthUser | null): boolean {
  if (!user) {
    return false
  }

  return (
    user.permissions.includes('alerts.read') ||
    user.permissions.includes('alerts.read.zone') ||
    user.permissions.includes('alerts.read.all')
  )
}

export function canConfirmAlerts(user: AuthUser | null): boolean {
  return Boolean(user?.permissions.includes('alerts.confirm'))
}

export function canRejectAlerts(user: AuthUser | null): boolean {
  return Boolean(user?.permissions.includes('alerts.reject'))
}
