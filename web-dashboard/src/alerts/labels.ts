const STATUS_LABELS: Record<string, string> = {
  a_qualifier: 'À qualifier',
  confirmee: 'Confirmée',
  rejetee: 'Rejetée',
}

const EPISODE_LABELS: Record<string, string> = {
  active: 'En cours',
  ended: 'Terminé',
}

const OBSERVATION_LABELS: Record<string, string> = {
  nouvelle: 'Nouvelle observation',
  persistante: 'Anomalie persistante',
  disparue: 'Anomalie disparue',
  source_changed: 'Changement de nature des données',
}

const EVENT_LABELS: Record<string, string> = {
  episode_opened: 'Épisode ouvert',
  episode_persisted: 'Anomalie persistante',
  episode_ended: 'Épisode terminé',
  alert_confirmed: 'Alerte confirmée',
  alert_rejected: 'Alerte rejetée',
}

const REASON_LABELS: Record<string, string> = {
  seuils_atteints: 'Seuils expérimentaux atteints',
  absence_de_donnees: 'Absence de données',
  seuil_abonnes_non_atteint: 'Seuil d’abonnés non atteint',
  seuil_ratio_non_atteint: 'Seuil de proportion non atteint',
  donnees_mixtes_non_melangees: 'Données mixtes non mélangées',
  zone_inconnue: 'Zone inconnue',
  zone_declaree_profil: 'Zone déclarée dans le profil',
}

const EXCLUSION_LABELS: Record<string, string> = {
  regle_mesures_desactivee: 'Règle des mesures désactivée',
  session_incomplete: 'Session incomplète',
  session_zone_non_fiable: 'Zone de session non fiable',
  mesure_absente: 'Mesure absente',
  mesure_invalide: 'Mesure invalide',
  serveur_unknown: 'État du serveur de mesure inconnu',
  serveur_unavailable: 'Serveur de mesure indisponible',
  serveur_degraded: 'Serveur de mesure dégradé',
  diagnostic_absent: 'Diagnostic absent',
  diagnostic_inconclusif: 'Diagnostic inconclusif',
  diagnostic_inexploitable: 'Diagnostic inexploitable',
  regle_signalements_desactivee: 'Règle des signalements désactivée',
  signalement_supprime: 'Signalement supprimé',
  signalement_rejete: 'Signalement rejeté',
  signalement_zone_non_fiable: 'Zone de signalement non fiable',
  categorie_inconnue: 'Catégorie inconnue',
  signalement_wifi_exclu: 'Signalement Wi-Fi exclu',
  signalement_autre_exclu: 'Signalement « autre » exclu',
}

const EVIDENCE_LABELS: Record<string, string> = {
  sample_size: 'Abonnés évalués',
  distinct_subscribers: 'Abonnés en anomalie',
  abnormal_ratio: 'Proportion anormale',
  technical_signal_count: 'Signaux techniques',
  report_signal_count: 'Signaux de signalement',
  config_version: 'Version de configuration',
  engine_version: 'Version du moteur',
  window_started_at: 'Début de fenêtre',
  window_ended_at: 'Fin de fenêtre',
  zone_limit: 'Provenance de zone',
}

export const ABIDJAN_TIME_NOTICE = "Les dates sont affichées en heure d'Abidjan (UTC)."

function fallbackLabel(value: string | null | undefined): string {
  if (value === null || value === undefined || value.trim() === '') {
    return 'non disponible'
  }
  return `Valeur non reconnue : ${value}`
}

function mapLabel(table: Record<string, string>, value: string | null | undefined): string {
  if (value === null || value === undefined || value.trim() === '') {
    return 'non disponible'
  }
  return table[value] ?? fallbackLabel(value)
}

export function statusLabel(value: string | null | undefined): string {
  return mapLabel(STATUS_LABELS, value)
}

export function episodeLabel(value: string | null | undefined): string {
  return mapLabel(EPISODE_LABELS, value)
}

export function observationLabel(value: string | null | undefined): string {
  return mapLabel(OBSERVATION_LABELS, value)
}

export function eventLabel(value: string | null | undefined): string {
  return mapLabel(EVENT_LABELS, value)
}

export function reasonLabel(value: string | null | undefined): string {
  return mapLabel(REASON_LABELS, value)
}

export function exclusionLabel(value: string | null | undefined): string {
  return mapLabel(EXCLUSION_LABELS, value)
}

export function evidenceLabel(value: string): string {
  return EVIDENCE_LABELS[value] ?? fallbackLabel(value)
}

export function formatRatio(value: number | null | undefined): string {
  if (value === null || value === undefined || Number.isNaN(value)) {
    return 'non disponible'
  }
  return `${Math.round(value * 1000) / 10} %`
}

export function formatCount(value: number | null | undefined): string {
  if (value === null || value === undefined || Number.isNaN(value)) {
    return 'non disponible'
  }
  return String(value)
}

export function formatAbidjanDate(value: string | null | undefined): string {
  if (value === null || value === undefined || value.trim() === '') {
    return 'non disponible'
  }

  const date = new Date(value)
  if (Number.isNaN(date.getTime())) {
    return 'date invalide'
  }

  const formatted = new Intl.DateTimeFormat('fr-FR', {
    timeZone: 'Africa/Abidjan',
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hour12: false,
  }).format(date)

  return `${formatted}, heure d'Abidjan (UTC)`
}

export function formatEvidenceValue(key: string, value: unknown): string {
  if (value === null || value === undefined) {
    return 'non disponible'
  }
  if (key === 'abnormal_ratio' && typeof value === 'number') {
    return formatRatio(value)
  }
  if ((key === 'window_started_at' || key === 'window_ended_at') && typeof value === 'string') {
    return formatAbidjanDate(value)
  }
  if (key === 'zone_limit' && typeof value === 'string') {
    return reasonLabel(value)
  }
  if (typeof value === 'object') {
    return JSON.stringify(value)
  }
  return String(value)
}

export function formatExclusions(exclusions: unknown): string[] {
  if (Array.isArray(exclusions)) {
    return exclusions.map((item) => exclusionLabel(String(item)))
  }
  if (exclusions && typeof exclusions === 'object') {
    return Object.entries(exclusions as Record<string, unknown>).map(([code, count]) => {
      const label = exclusionLabel(code)
      return typeof count === 'number' ? `${label} (${count})` : label
    })
  }
  return []
}
