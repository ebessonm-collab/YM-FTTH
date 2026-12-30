import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createRouter, createWebHistory } from 'vue-router'
import AlertDetailView from '../views/AlertDetailView.vue'
import AlertsListView from '../views/AlertsListView.vue'
import LoginView from '../views/LoginView.vue'
import { clearSession, login } from '../auth/session'

const simulatedAlert = {
  id: '11111111-1111-4111-8111-111111111111',
  zone_id: 'zone-1',
  zone_code: 'LOME-DEMO',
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
  window_started_at: '2026-12-30T10:00:00+00:00',
  last_observed_at: '2026-12-30T10:15:00+00:00',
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
  is_simulated: false,
  simulation_label: null,
  observation_state: 'nouvelle',
}

const detailPayload = {
  ...simulatedAlert,
  reasons: ['seuil_abonnes_atteint'],
  exclusions: ['signalement_wifi_exclu'],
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
        zone_limit: 'zone_declaree_profil',
        subscriber_email: 'hidden.subscriber@example.test',
      },
    },
  ],
  observations: [
    {
      observed_at: '2026-12-30T10:15:00+00:00',
      sample_size: 12,
      distinct_subscribers: 6,
      abnormal_ratio: 0.5,
      candidate: true,
    },
  ],
  comments: [],
  events: [
    {
      event_type: 'episode_opened',
      from_status: null,
      to_status: 'a_qualifier',
      created_at: '2026-12-30T10:00:00+00:00',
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

async function loginAs(role: RoleName): Promise<void> {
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
              roles: [role],
              permissions: rolePermissions[role],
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

  it('affiche la liste, le bandeau de simulation et la zone déclarée', async () => {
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

    expect(wrapper.text()).toContain('LOME-DEMO')
    expect(wrapper.text()).toContain('active')
    expect(wrapper.text()).toContain('persistante')
    expect(wrapper.text()).toContain('a_qualifier')
    expect(wrapper.text()).toContain('6')
    expect(wrapper.text()).toContain('50 %')
    expect(wrapper.text()).toContain('2026-12-30-c1')
    expect(wrapper.get('[data-testid="simulation-banner"]').text()).toContain(
      'Simulation — données fictives',
    )
    expect(wrapper.text()).toContain(
      "Zone déclarée dans le profil — ce n'est pas une localisation physique vérifiée",
    )
    expect(wrapper.text()).toContain('Une alerte est un signal à qualifier, pas un incident confirmé.')
    expect(wrapper.text()).toContain('Ce ne sont pas des valeurs officielles de Moov Africa.')
    expect(wrapper.text()).not.toContain('Afi Demo')
    expect(wrapper.text()).not.toContain('afi.abonne@example.test')
    expect(wrapper.text()).not.toContain('+22890000000')
    expect(wrapper.text().toLowerCase()).not.toContain('carte')
    expect(wrapper.html()).not.toContain('leaflet')
    expect(localStorage.getItem('token')).toBeNull()
  })

  it('masque le bandeau de simulation pour une alerte réelle', async () => {
    await loginAs('analyst')
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: [realAlert],
          meta: { request_id: 'alerts-real', demo_mode: false },
        }),
      ),
    )

    const router = makeRouter()
    const wrapper = mount(AlertsListView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.find('[data-testid="simulation-banner"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('nouvelle')
    expect(wrapper.text()).toContain(
      "Zone déclarée dans le profil — ce n'est pas une localisation physique vérifiée",
    )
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
    expect(wrapper.text()).toContain('zone_declaree_profil')
    expect(wrapper.text()).toContain('sample_size : 12')
    expect(wrapper.text()).toContain('episode_opened')
    expect(wrapper.text()).toContain('candidate')
    expect(wrapper.text()).not.toContain('Afi Demo')
    expect(wrapper.text()).not.toContain('afi.abonne@example.test')
    expect(wrapper.text()).not.toContain('hidden.subscriber@example.test')
    expect(wrapper.text()).not.toContain('+22890000000')
    expect(wrapper.find('[data-testid="confirm-alert"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="reject-alert"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Lecture seule pour ce rôle')
  })

  it('masque le bandeau de simulation sur le détail d’une alerte réelle', async () => {
    await loginAs('analyst')
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(true, 200, {
          data: { ...detailPayload, ...realAlert, is_simulated: false, simulation_label: null },
          meta: { request_id: 'alert-real', demo_mode: false },
        }),
      ),
    )

    const router = makeRouter()
    await router.push(`/alerts/${realAlert.id}`)
    await router.isReady()
    const wrapper = mount(AlertDetailView, { global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.find('[data-testid="simulation-banner"]').exists()).toBe(false)
    expect(wrapper.text()).toContain(
      "Zone déclarée dans le profil — ce n'est pas une localisation physique vérifiée",
    )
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
})
