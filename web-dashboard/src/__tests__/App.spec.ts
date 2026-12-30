import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createRouter, createWebHistory } from 'vue-router'
import App from '../App.vue'
import LoginView from '../views/LoginView.vue'
import HomeView from '../views/HomeView.vue'
import { clearSession } from '../auth/session'

describe('Dashboard auth', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
    clearSession()
    localStorage.clear()
  })

  it('redirige un visiteur anonyme vers la connexion', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: false,
        json: async () => ({
          error: { code: 'unauthenticated', message: 'Authentification requise.' },
        }),
      }),
    )

    const router = createRouter({
      history: createWebHistory(),
      routes: [
        { path: '/login', name: 'login', component: LoginView, meta: { public: true } },
        { path: '/', name: 'home', component: HomeView },
      ],
    })

    router.beforeEach(async (to) => {
      if (!to.meta.public) {
        return { name: 'login' }
      }
      return true
    })

    const wrapper = mount(App, {
      global: { plugins: [router] },
    })
    await router.push('/')
    await router.isReady()
    await flushPromises()

    expect(wrapper.text()).toContain('Connexion dashboard')
    expect(wrapper.text()).toContain('Données de démonstration / simulation')
    expect(localStorage.getItem('token')).toBeNull()
  })

  it('connecte le dashboard par cookie sans écrire de jeton dans localStorage', async () => {
    const fetchMock = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
      const url = String(input)
      if (url.includes('/sanctum/csrf-cookie')) {
        return { ok: true, status: 204, json: async () => ({}) }
      }
      if (url.includes('/auth/login')) {
        expect(init?.credentials).toBe('include')
        return {
          ok: true,
          json: async () => ({
            data: {
              auth_mode: 'cookie',
              user: {
                id: 1,
                name: 'Admin Démo',
                email: 'admin.demo@example.test',
                account_kind: 'demo',
                status: 'active',
                email_verified: true,
                roles: ['administrator'],
                permissions: ['operator.access', 'diagnosis.read.all', 'reports.read.all', 'reports.qualify', 'tests.read.zone'],
                is_simulated: true,
                simulation_label: 'compte_demonstration',
              },
            },
            meta: { request_id: 'login-test', demo_mode: true },
          }),
        }
      }
      if (url.includes('/operator/reports') || url.includes('/operator/tests')) {
        return {
          ok: true,
          json: async () => ({
            data: [],
            meta: { request_id: 'reports-test', demo_mode: true },
          }),
        }
      }
      if (url.includes('/health')) {
        return {
          ok: true,
          json: async () => ({
            data: {
              status: 'ok',
              service: 'moov-connect-ai-api',
              version: '0.2.0',
              database: 'ok',
              postgis: 'ok',
            },
            meta: { request_id: 'health-test', demo_mode: true },
          }),
        }
      }
      return {
        ok: false,
        json: async () => ({ error: { code: 'unauthenticated', message: 'Authentification requise.' } }),
      }
    })
    vi.stubGlobal('fetch', fetchMock)

    const router = createRouter({
      history: createWebHistory(),
      routes: [
        { path: '/login', name: 'login', component: LoginView, meta: { public: true } },
        { path: '/', name: 'home', component: HomeView },
      ],
    })

    const wrapper = mount(App, {
      global: { plugins: [router] },
    })
    await router.push('/login')
    await router.isReady()
    await flushPromises()

    await wrapper.find('input[type="email"]').setValue('admin.demo@example.test')
    await wrapper.find('input[type="password"]').setValue('DemoLocalOnly-2026!')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    await router.push('/')
    await flushPromises()

    expect(wrapper.text()).toContain('Dashboard opérateur')
    expect(wrapper.text()).toContain('admin.demo@example.test')
    expect(wrapper.text()).toContain('cookie de session Sanctum')
    expect(wrapper.text()).toContain('Perte de paquets : non disponible')
    expect(wrapper.text()).toContain('Variation du temps de réponse HTTP')
    expect(wrapper.text()).toContain('Ce n’est pas un jitter réseau au sens strict.')
    expect(wrapper.text()).toContain('Diagnostic d’un test')
    expect(wrapper.text()).toContain('Consultation en lecture seule')
    expect(wrapper.text()).toContain('Signalements de la zone')
    expect(wrapper.text()).toContain('Liste opérateur des tests')
    expect(localStorage.getItem('token')).toBeNull()
    expect(localStorage.getItem('auth_token')).toBeNull()
  })

  it('affiche un diagnostic en lecture seule après consultation', async () => {
    const fetchMock = vi.fn(async (input: RequestInfo | URL) => {
      const url = String(input)
      if (url.includes('/health')) {
        return {
          ok: true,
          json: async () => ({
            data: {
              status: 'ok',
              service: 'moov-connect-ai-api',
              version: '0.4.0',
              database: 'ok',
              postgis: 'ok',
            },
            meta: { request_id: 'health-test', demo_mode: true },
          }),
        }
      }
      if (url.includes('/diagnosis')) {
        return {
          ok: true,
          json: async () => ({
            data: {
              test_session_id: '3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210',
              diagnostic_status: 'conclusive',
              conclusion_code: 'degradation_probable_wifi',
              conclusion_label: 'Dégradation probable du Wi-Fi local',
              confidence: 0.57,
              packet_loss_available: false,
              packet_loss_label: 'non disponible',
              hypotheses: [
                {
                  code: 'degradation_probable_wifi',
                  label: 'Le signal Wi-Fi observé est faible pendant un débit bas.',
                  confidence: 0.57,
                },
              ],
              limitations: [
                {
                  code: 'perte_de_paquets_non_disponible',
                  label: 'La perte de paquets reste non disponible.',
                },
              ],
              recommendations: [
                {
                  code: 'wifi_rapprocher_routeur',
                  body: 'Rapprochez-vous du routeur, puis relancez un test.',
                },
              ],
              disclaimer: 'Hypothèses, pas une confirmation de panne.',
              engine_version: '4.0.0',
              ruleset_version: '2026-12-30-r2',
            },
            meta: { request_id: 'diag-test', demo_mode: true },
          }),
        }
      }
      return {
        ok: false,
        json: async () => ({ error: { code: 'unauthenticated', message: 'Authentification requise.' } }),
      }
    })
    vi.stubGlobal('fetch', fetchMock)

    const { login } = await import('../auth/session')
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL) => {
        const url = String(input)
        if (url.includes('/sanctum/csrf-cookie')) {
          return { ok: true, status: 204, json: async () => ({}) }
        }
        if (url.includes('/auth/login')) {
          return {
            ok: true,
            json: async () => ({
              data: {
                auth_mode: 'cookie',
                user: {
                  id: 1,
                  name: 'Admin Démo',
                  email: 'admin.demo@example.test',
                  account_kind: 'demo',
                  status: 'active',
                  email_verified: true,
                  roles: ['administrator'],
                  permissions: ['operator.access', 'diagnosis.read.all', 'reports.read.all', 'reports.qualify', 'tests.read.zone'],
                  is_simulated: true,
                  simulation_label: 'compte_demonstration',
                },
              },
              meta: { request_id: 'login-test', demo_mode: true },
            }),
          }
        }
        return fetchMock(input)
      }),
    )
    await login('admin.demo@example.test', 'DemoLocalOnly-2026!')

    const router = createRouter({
      history: createWebHistory(),
      routes: [
        { path: '/login', name: 'login', component: LoginView, meta: { public: true } },
        { path: '/', name: 'home', component: HomeView },
      ],
    })
    const wrapper = mount(App, { global: { plugins: [router] } })
    await router.push('/')
    await router.isReady()
    await flushPromises()

    await wrapper.find('input[type="text"]').setValue('3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210')
    await wrapper.findAll('button').find((button) => button.text().includes('Afficher le diagnostic'))?.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Dégradation probable du Wi-Fi local')
    expect(wrapper.text()).toContain('non disponible')
    expect(wrapper.text()).toContain('Hypothèses, pas une confirmation de panne.')
  })
})
