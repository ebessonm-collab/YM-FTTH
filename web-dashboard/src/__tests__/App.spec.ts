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
                permissions: ['operator.access'],
                is_simulated: true,
                simulation_label: 'compte_demonstration',
              },
            },
            meta: { request_id: 'login-test', demo_mode: true },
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
    expect(localStorage.getItem('token')).toBeNull()
    expect(localStorage.getItem('auth_token')).toBeNull()
  })
})
