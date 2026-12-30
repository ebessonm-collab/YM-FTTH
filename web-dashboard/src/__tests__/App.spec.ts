import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import App from '../App.vue'

describe('App', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
  })

  it('affiche le socle et le bandeau de simulation', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: true,
        json: async () => ({
          data: {
            status: 'ok',
            service: 'moov-connect-ai-api',
            version: '0.1.0',
            database: 'ok',
            postgis: 'ok',
          },
          meta: {
            request_id: 'test-request-id',
            demo_mode: true,
          },
        }),
      }),
    )

    const wrapper = mount(App)
    await flushPromises()

    expect(wrapper.text()).toContain('Dashboard opérateur — socle')
    expect(wrapper.text()).toContain('Données de démonstration / simulation')
    expect(wrapper.text()).toContain('moov-connect-ai-api')
    expect(wrapper.text()).toContain('PostGIS')
  })
})
