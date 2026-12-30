import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createRouter, createWebHistory } from 'vue-router'
import AlertDetailView from '../views/AlertDetailView.vue'
import AlertsListView from '../views/AlertsListView.vue'
import LoginView from '../views/LoginView.vue'
import { formatAbidjanDate, observationLabel } from '../alerts/labels'
import { clearSession, login } from '../auth/session'

const simulatedAlert = {
  id: '11111111-1111-4111-8111-111111111111',
  zone_id: 'zone-1',
  zone_code: 'ZONE-DEMO-NORD',
  alert_type: 'degradation_collective',
  rule_code: 'acces_collectif',
  status: 'a_qualifier',
  episode_state: 'active',
  observation_state: 'persistante',
  sample_size: 12,
  distinct_subscribers: 6,
  abnormal_ratio: 0.5,
  config_version: '2026-12-30-c1',
  engine_version: '6.0.0',
  window_started_at: '2026-12-30T09:50:00+00:00',
  last_observed_at: '2026-12-30T10:05:00+00:00',
  ended_at: null,
  is_simulated: true,
  simulation_label: 'Simulation — données fictives',
  zone_limit: 'zone_declaree_profil',
  zone_limit_label: 'Zone déclarée dans le profil, copiée par le serveur. Ce n\'est pas une position certifiée.',
  disclaimer: 'Alerte candidate à qualifier. Ce n\'est pas une confirmation de panne.',
  subscriber_name: 'Afi Demo',
  subscriber_email: 'afi.abonne@example.test',
  subscriber_phone: '+22890000000',
}

const realAlert = {
  ...simulatedAlert,
  id: '22222222-2222-4222-8222-222222222222',
  zone_code: 'ZONE-DEMO-SUD',
  observation_state: 'nouvelle',
  sample_size: 10,
  distinct_subscribers: 4,
  abnormal_ratio: 0.4,
  window_started_at: '2026-12-30T09:45:00+00:00',
  last_observed_at: '2026-12-30T10:00:00+00:00',
  is_simulated: false,
  simulation_label: null,
}

const persistanteObservations = [
  {
    observed_at: '2026-12-30T10:00:00+00:00',
    sample_size: 12,
    distinct_subscribers: 6,
    abnormal_ratio: 0.5,
    candidate: true,
  },
  {
    observed_at: '2026-12-30T10:05:00+00:00',
    sample_size: 12,
    distinct_subscribers: 6,
    abnormal_ratio: 0.5,
    candidate: true,
  },
]

const detailPayload = {
  ...simulatedAlert,
  reasons: ['seuils_atteints'],
  exclusions: { signalement_wifi_exclu: 1 },
  source_contribution: { technical: 4, reports: 2 },
  evidence: [
    {
      id: 'ev-1',
      evidence_type: 'agregat_zone',
      payload: {
        sample_size: 12,
        distinct_subscribers: 6,
        abnormal_ratio: 0.5,
        technical_signal_count: 4,
        report_signal_count: 2,
        config_version: '2026-12-30-c1',
        engine_version: '6.0.0',
        window_started_at: '2026-12-30T09:50:00+00:00',
        window_ended_at: '2026-12-30T10:05:00+00:00',
        zone_limit: 'zone_declaree_profil',
        subscriber_email: 'hidden.subscriber@example.test',
      },
    },
  ],
  observations: persistanteObservations,
  comments: [],
  events: [
    {
      event_type: 'episode_opened',
      from_status: null,
      to_status: 'a_qualifier',
      created_at: '2026-12-30T10:00:00+00:00',
    },
    {
      event_type: 'episode_persisted',
      from_status: 'a_qualifier',
      to_status: 'a_qualifier',
      created_at: '2026-12-30T10:05:00+00:00',
    },
  ],
}

const realDetailPayload = {
  ...detailPayload,
  ...realAlert,
  observations: [
    {
      observed_at: '2026-12-30T10:00:00+00:00',
      sample_size: 10,
      distinct_subscribers: 4,
      abnormal_ratio: 0.4,
      candidate: true,
    },
  ],
  events: [
    {
      event_type: 'episode_opened',
      from_status: null,
      to_status: 'a_qualifier',
      created_at: '2026-12-30T10:00:00+00:00',
    },
  ],
  evidence: [
    {
      id: 'ev-2',
      evidence_type: 'agregat_zone',
      payload: {
        sample_size: 10,
        distinct_subscribers: 4,
        abnormal_ratio: 0.4,
        technical_signal_count: 4,
        report_signal_count: 0,
        config_version: '2026-12-30-c1',
        engine_version: '6.0.0',
        window_started_at: '2026-12-30T09:45:00+00:00',
        window_ended_at: '2026-12-30T10:00:00+00:00',
        zone_limit: 'zone_declaree_profil',
      },
    },
  ],
}

type RoleName = 'analyst' | 'support_agent' | 'supervisor' | 'administrator'

const rolePermissions: Record<RoleName, string[]> = {
  analyst: ['operator.access', 'alerts.read', 'alerts.read.zone'],
  support_agent: ['operator.access', 'alerts.read', 'alerts.read.zone', 'alerts.confirm', 'alerts.reject'],
  supervisor: ['operator.access', 'alerts.read', 'alerts.read.zone', 'alerts.confirm', 'alerts.reject'],
  administrator: [
    'operator.access',
    'alerts.read',
    'alerts.read.zone',
    'alerts.read.all',
    'alerts.confirm',
    'alerts.reject',
  ],
}

function jsonResponse(ok: boolean, status: number, body: unknown) {
  return {
    ok,
    status,
    json: async () => body,
  }
}

async function loginWithPermissions(permissions: string[], roles: string[] = ['support_agent']): Promise<void> {
  vi.stubGlobal(
    'fetch',
    vi.fn(async (input: RequestInfo | URL) => {
      const url = String(input)
      if (url.includes('/sanctum/csrf-cookie')) {
        return jsonResponse(true, 204, {})
      }
      if (url.includes('/auth/login')) {
        return jsonResponse(true, 200, {
          data: {
            auth_mode: 'cookie',
            user: {
              id: 7,
              name: 'Operateur Demo',
              email: 'operateur.demo@example.test',
              account_kind: 'demo',
              status: 'active',
              email_verified: true,
              roles,
              permissions,
              is_simulated: true,
              simulation_label: 'compte_demonstration',
            },
          },
          meta: { request_id: 'login-test', demo_mode: true },
        })
      }
      return jsonResponse(false, 401, {
        error: { code: 'unauthenticated', message: 'Authentification requise.' },
      })
    }),
  )
  await login('operateur.demo@example.test', 'DemoLocalOnly-2026!')
}

async function loginAs(role: RoleName): Promise<void> {
  await loginWithPermissions(rolePermissions[role], [role])
}

function makeRouter() {
  return createRouter({
    history: createWebHistory(),
    routes: [
      { path: '/login', name: 'login', component: LoginView, meta: { public: true } },
      { path: '/alerts', name: 'alerts', component: AlertsListView },
      { path: '/alerts/:id', name: 'alert-detail', component: AlertDetailView },
    ],
  })
}

describe('Dashboard alertes', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
    clearSession()
    localStorage.clear()
  })

  it('affiche la liste en français, les indicateurs distincts et la zone déclarée', async () => {
    await loginAs('analyst')
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL) => {
        const url = String(input)
        if (url.includes('/operator/alerts')) {
          return jsonResponse(true, 200, {
            data: [simulatedAlert],
            meta: { request_id: 'alerts-test', demo_mode: true, page: 1, per_page: 20, total: 1 },
          })
        }
        return jsonResponse(false, 401, {
          error: { code: 'unauthenticated', message: 'Authentification requise.' },
        })
      }),
    )

    const router = makeRouter()
    const wrapper = mount(AlertsListView, { global: { plugins: [router] } })
    await router.push('/alerts')
    await flushPromises()

    expect(wrapper.text()).toContain('ZONE-DEMO-NORD')
    expect(wrapper.text()).toContain('En cours')
    expect(wrapper.text()).toContain('Anomalie persistante')
    expect(wrapper.text()).toContain('À qualifier')
    expect(wrapper.text()).toContain('Abonnés évalués')
    expect(wrapper.text()).toContain('Abonnés en anomalie')
    expect(wrapper.text()).toContain('Proportion anormale')
    expect(wrapper.text()).toContain('12')
    expect(wrapper.text()).toContain('6')
    expect(wrapper.text()).toContain('50 %')
    expect(wrapper.text()).toContain(formatAbidjanDate(simulatedAlert.last_observed_at))
    expect(wrapper.text()).toContain("heure d'Abidjan (UTC)")
    expect(wrapper.find('[data-testid="simulation-banner"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="simulation-label"]').text()).toContain(
      'Simulation — données fictives',
    )
    expect(wrapper.text()).toContain(
      "Zone déclarée dans le profil — ce n'est pas une localisation physique vérifiée.",
    )
    expect(wrapper.text()).toContain('Une alerte est un signal à qualifier, pas un incident confirmé.')
    expect(wrapper.text()).toContain('Les seuils affichés sont expérimentaux.')
    expect(wrapper.text()).not.toContain('Afi Demo')
    expect(wrapper.text()).not.toContain('afi.abonne@example.test')
    expect(wrapper.text()).not.toContain('+22890000000')
    expect(wrapper.text().toLowerCase()).not.toContain('carte')
    expect(wrapper.html()).not.toContain('leaflet')
    expect(wrapper.text().toLowerCase()).not.toContain('coupure de fibre')
    expect(localStorage.getItem('token')).toBeNull()
  })

  it('n’affiche pas de bandeau global sur une liste mixte réelle et simulée', async () => {
    await loginAs('analyst')
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: [realAlert, simulatedAlert],
          meta: { request_id: 'alerts-mixed', demo_mode: true },
        }),
      ),
    )

    const router = makeRouter()
    const wrapper = mount(AlertsListView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.find('[data-testid="simulation-banner"]').exists()).toBe(false)
    const simulatedRow = wrapper.get(`[data-testid="alert-row-${simulatedAlert.id}"]`)
    const realRow = wrapper.get(`[data-testid="alert-row-${realAlert.id}"]`)
    expect(simulatedRow.text()).toContain('Simulation — données fictives')
    expect(realRow.text()).not.toContain('Simulation — données fictives')
    expect(realRow.text()).toContain('Nouvelle observation')
    expect(realRow.text()).toContain('40 %')
    expect(wrapper.text()).toContain(
      "Zone déclarée dans le profil — ce n'est pas une localisation physique vérifiée.",
    )
  })

  it('masque toute mention de simulation pour une alerte réelle même si demo_mode est vrai', async () => {
    await loginAs('analyst')
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: [realAlert],
          meta: { request_id: 'alerts-real', demo_mode: true },
        }),
      ),
    )

    const router = makeRouter()
    const wrapper = mount(AlertsListView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.find('[data-testid="simulation-banner"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="simulation-label"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Simulation — données fictives')
  })

  it('affiche le détail agrégé sans identité d’abonné', async () => {
    await loginAs('analyst')
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL) => {
        const url = String(input)
        if (url.includes('/operator/alerts/')) {
          return jsonResponse(true, 200, {
            data: detailPayload,
            meta: { request_id: 'alert-detail', demo_mode: true },
          })
        }
        return jsonResponse(false, 404, {
          error: { code: 'not_found', message: 'Cette ressource est introuvable.' },
        })
      }),
    )

    const router = makeRouter()
    await router.push(`/alerts/${simulatedAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.get('[data-testid="simulation-banner"]').text()).toContain(
      'Simulation — données fictives',
    )
    expect(wrapper.get('[data-testid="zone-notice"]').text()).toContain(
      "Zone déclarée dans le profil — ce n'est pas une localisation physique vérifiée.",
    )
    expect(wrapper.text()).not.toContain(
      'Zone déclarée dans le profil, copiée par le serveur. Ce n\'est pas une position certifiée.',
    )
    expect(wrapper.text()).toContain('ZONE-DEMO-NORD')
    expect(wrapper.text()).toContain('Abonnés évalués : 12')
    expect(wrapper.text()).toContain('Abonnés en anomalie : 6')
    expect(wrapper.text()).toContain('Proportion anormale : 50 %')
    expect(wrapper.text()).toContain('Épisode ouvert')
    expect(wrapper.text()).toContain('Anomalie persistante')
    expect(wrapper.text()).not.toContain('À qualifier → À qualifier')
    expect(wrapper.text()).toContain('observation positive')
    expect(wrapper.text()).toContain(formatAbidjanDate('2026-12-30T10:05:00+00:00'))
    expect(wrapper.text()).not.toContain('Afi Demo')
    expect(wrapper.text()).not.toContain('afi.abonne@example.test')
    expect(wrapper.text()).not.toContain('hidden.subscriber@example.test')
    expect(wrapper.text()).not.toContain('+22890000000')
    expect(wrapper.find('[data-testid="confirm-alert"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="reject-alert"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Lecture seule pour ce rôle')
    expect(detailPayload.observations).toHaveLength(2)
    expect(detailPayload.observations.every((item) => item.candidate)).toBe(true)
  })

  it('masque le bandeau de simulation sur le détail d’une alerte réelle', async () => {
    await loginAs('analyst')
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: realDetailPayload,
          meta: { request_id: 'alert-real', demo_mode: true },
        }),
      ),
    )

    const router = makeRouter()
    await router.push(`/alerts/${realAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.find('[data-testid="simulation-banner"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Simulation — données fictives')
    expect(wrapper.text()).toContain(
      "Zone déclarée dans le profil — ce n'est pas une localisation physique vérifiée.",
    )
    expect(wrapper.text()).toContain('Nouvelle observation')
    expect(wrapper.text()).toContain('Abonnés évalués : 10')
    expect(wrapper.text()).toContain('Abonnés en anomalie : 4')
    expect(wrapper.text()).toContain('Proportion anormale : 40 %')
  })

  it.each(['support_agent', 'supervisor', 'administrator'] as RoleName[])(
    'affiche les boutons de qualification pour %s',
    async (role) => {
      await loginAs(role)
      vi.stubGlobal(
        'fetch',
        vi.fn(async () =>
          jsonResponse(true, 200, {
            data: detailPayload,
            meta: { request_id: 'alert-qualify', demo_mode: true },
          }),
        ),
      )

      const router = makeRouter()
      await router.push(`/alerts/${simulatedAlert.id}`)
      await router.isReady()
      const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
      await flushPromises()

      expect(wrapper.find('[data-testid="confirm-alert"]').exists()).toBe(true)
      expect(wrapper.find('[data-testid="reject-alert"]').exists()).toBe(true)
    },
  )

  it('affiche seulement Confirmer si seule alerts.confirm est présente', async () => {
    await loginWithPermissions(['operator.access', 'alerts.read', 'alerts.read.zone', 'alerts.confirm'])
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: detailPayload,
          meta: { request_id: 'alert-confirm-only', demo_mode: true },
        }),
      ),
    )

    const router = makeRouter()
    await router.push(`/alerts/${simulatedAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.find('[data-testid="confirm-alert"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="reject-alert"]').exists()).toBe(false)
  })

  it('affiche seulement Rejeter si seule alerts.reject est présente', async () => {
    await loginWithPermissions(['operator.access', 'alerts.read', 'alerts.read.zone', 'alerts.reject'])
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: detailPayload,
          meta: { request_id: 'alert-reject-only', demo_mode: true },
        }),
      ),
    )

    const router = makeRouter()
    await router.push(`/alerts/${simulatedAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.find('[data-testid="confirm-alert"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="reject-alert"]').exists()).toBe(true)
  })

  it('masque toute action si aucune permission de qualification n’est présente', async () => {
    await loginWithPermissions(['operator.access', 'alerts.read', 'alerts.read.zone'])
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: detailPayload,
          meta: { request_id: 'alert-no-qualify', demo_mode: true },
        }),
      ),
    )

    const router = makeRouter()
    await router.push(`/alerts/${simulatedAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.find('[data-testid="confirm-alert"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="reject-alert"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Lecture seule pour ce rôle')
  })

  it('bloque un rejet sans motif côté interface', async () => {
    await loginAs('support_agent')
    const fetchMock = vi.fn(async (input: RequestInfo | URL) => {
      const url = String(input)
      if (url.includes('/reject')) {
        throw new Error('Le rejet ne doit pas partir sans motif.')
      }
      return jsonResponse(true, 200, {
        data: detailPayload,
        meta: { request_id: 'alert-reject-ui', demo_mode: true },
      })
    })
    vi.stubGlobal('fetch', fetchMock)

    const router = makeRouter()
    await router.push(`/alerts/${simulatedAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    await wrapper.get('[data-testid="reject-alert"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-testid="action-error"]').text()).toContain(
      'Le motif de rejet est obligatoire.',
    )
    expect(fetchMock.mock.calls.some(([input]) => String(input).includes('/reject'))).toBe(false)
  })

  it.each([
    [403, 'forbidden', 'Accès interdit.'],
    [409, 'conflict', 'Cette alerte a déjà été qualifiée.'],
    [422, 'validation_failed', 'Les données envoyées sont invalides.'],
  ] as const)('affiche une erreur %s renvoyée par le backend', async (status, code, message) => {
    await loginAs('support_agent')
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL) => {
        const url = String(input)
        if (url.includes('/confirm')) {
          return jsonResponse(false, status, {
            error: {
              code,
              message,
              details: status === 422 ? { reason: ['Le motif de rejet est obligatoire.'] } : undefined,
            },
          })
        }
        return jsonResponse(true, 200, {
          data: detailPayload,
          meta: { request_id: 'alert-error', demo_mode: true },
        })
      }),
    )

    const router = makeRouter()
    await router.push(`/alerts/${simulatedAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    await wrapper.get('[data-testid="confirm-alert"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-testid="action-error"]').text()).toContain(`Erreur ${status}`)
    expect(wrapper.get('[data-testid="action-error"]').text()).toContain(message)
  })

  it('affiche une erreur 404 sur un détail introuvable', async () => {
    await loginAs('analyst')
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(false, 404, {
          error: { code: 'not_found', message: 'Cette ressource est introuvable.' },
        }),
      ),
    )

    const router = makeRouter()
    await router.push('/alerts/missing')
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.text()).toContain('Erreur 404')
    expect(wrapper.text()).toContain('Cette ressource est introuvable.')
  })

  it('gère une date nulle ou invalide sans inventer d’horaire', () => {
    expect(formatAbidjanDate(null)).toBe('non disponible')
    expect(formatAbidjanDate('pas-une-date')).toBe('date invalide')
    expect(formatAbidjanDate('2026-12-30T10:05:00+00:00')).toContain("heure d'Abidjan (UTC)")
  })

  it('sélectionne la preuve de l’observation la plus récente parmi plusieurs preuves', async () => {
    await loginAs('analyst')
    const olderEvidence = {
      id: 'ev-old',
      evidence_type: 'agregat_zone',
      payload: {
        sample_size: 10,
        distinct_subscribers: 4,
        abnormal_ratio: 0.4,
        technical_signal_count: 3,
        report_signal_count: 1,
        config_version: '2026-12-30-c1',
        engine_version: '6.0.0',
        window_started_at: '2026-12-30T09:45:00+00:00',
        window_ended_at: '2026-12-30T10:00:00+00:00',
        zone_limit: 'zone_declaree_profil',
      },
    }
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: {
            ...detailPayload,
            evidence: [olderEvidence, detailPayload.evidence[0]],
          },
          meta: { request_id: 'alert-evidence-latest', demo_mode: true },
        }),
      ),
    )

    const router = makeRouter()
    await router.push(`/alerts/${simulatedAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.text()).toContain('Abonnés évalués : 12')
    expect(wrapper.text()).toContain('Abonnés en anomalie : 6')
    expect(wrapper.text()).toContain('Proportion anormale : 50 %')
    expect(wrapper.text()).toContain('Signaux techniques : 4')
    expect(wrapper.text()).not.toContain('Abonnés évalués : 10')
    expect(wrapper.text()).not.toContain('Proportion anormale : 40 %')
    expect(wrapper.text()).toContain('observation positive')
    expect(detailPayload.observations).toHaveLength(2)
  })

  it('n’invente pas de preuve si la liste est vide', async () => {
    await loginAs('analyst')
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: { ...detailPayload, evidence: [] },
          meta: { request_id: 'alert-evidence-empty', demo_mode: true },
        }),
      ),
    )

    const router = makeRouter()
    await router.push(`/alerts/${simulatedAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.text()).toContain('Aucune preuve agrégée.')
    expect(wrapper.text()).toContain('12 abonnés évalués')
    expect(wrapper.text()).toContain('6 abonnés en anomalie')
  })

  it('n’utilise pas une preuve sans date exploitable', async () => {
    await loginAs('analyst')
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: {
            ...detailPayload,
            evidence: [
              {
                id: 'ev-undated',
                evidence_type: 'agregat_zone',
                payload: {
                  sample_size: 99,
                  distinct_subscribers: 40,
                  abnormal_ratio: 0.9,
                },
              },
            ],
          },
          meta: { request_id: 'alert-evidence-undated', demo_mode: true },
        }),
      ),
    )

    const router = makeRouter()
    await router.push(`/alerts/${simulatedAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.text()).toContain('Aucune preuve agrégée datée exploitable.')
    expect(wrapper.text()).not.toContain('Abonnés évalués : 99')
    expect(wrapper.text()).not.toContain('Proportion anormale : 90 %')
  })

  it('n’affiche pas de transition identique pour episode_persisted', async () => {
    await loginAs('analyst')
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: detailPayload,
          meta: { request_id: 'alert-persist-event', demo_mode: true },
        }),
      ),
    )

    const router = makeRouter()
    await router.push(`/alerts/${simulatedAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.text()).toContain(
      `Anomalie persistante — ${formatAbidjanDate('2026-12-30T10:05:00+00:00')}`,
    )
    expect(wrapper.text()).not.toContain('À qualifier → À qualifier')
  })

  it('affiche une transition seulement lors d’un vrai changement de statut', async () => {
    await loginAs('analyst')
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: {
            ...detailPayload,
            status: 'confirmee',
            events: [
              ...detailPayload.events,
              {
                event_type: 'alert_confirmed',
                from_status: 'a_qualifier',
                to_status: 'confirmee',
                created_at: '2026-12-30T10:10:00+00:00',
              },
            ],
          },
          meta: { request_id: 'alert-confirm-event', demo_mode: true },
        }),
      ),
    )

    const router = makeRouter()
    await router.push(`/alerts/${simulatedAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.text()).toContain('Alerte confirmée')
    expect(wrapper.text()).toContain('À qualifier → Confirmée')
  })

  it('conserve un repli lisible pour un événement inconnu', async () => {
    await loginAs('analyst')
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: {
            ...detailPayload,
            events: [
              {
                event_type: 'episode_note_interne',
                from_status: 'a_qualifier',
                to_status: 'a_qualifier',
                created_at: '2026-12-30T10:06:00+00:00',
              },
            ],
          },
          meta: { request_id: 'alert-unknown-event', demo_mode: true },
        }),
      ),
    )

    const router = makeRouter()
    await router.push(`/alerts/${simulatedAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.text()).toContain('Valeur non reconnue : episode_note_interne')
    expect(wrapper.text()).toContain(formatAbidjanDate('2026-12-30T10:06:00+00:00'))
    expect(wrapper.text()).not.toContain('À qualifier → À qualifier')
  })

  it('affiche le libellé français du changement de nature des données', () => {
    expect(observationLabel('source_changed')).toBe('Changement de nature des données')
    expect(observationLabel('etat_inconnu')).toBe('Valeur non reconnue : etat_inconnu')
  })
})
