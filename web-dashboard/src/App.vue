<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { fetchHealth, type HealthData } from './api/health'

const loading = ref(true)
const errorMessage = ref('')
const health = ref<HealthData | null>(null)
const requestId = ref('')
const demoMode = ref(true)

async function loadHealth(): Promise<void> {
  loading.value = true
  errorMessage.value = ''

  try {
    const payload = await fetchHealth()
    health.value = payload.data
    requestId.value = payload.meta.request_id
    demoMode.value = payload.meta.demo_mode
  } catch (error) {
    health.value = null
    errorMessage.value =
      error instanceof Error ? error.message : 'Impossible de joindre l’API de socle.'
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  void loadHealth()
})
</script>

<template>
  <main class="page">
    <p class="banner">Données de démonstration / simulation — prototype Moov Connect AI, sans intégration aux systèmes de Moov Africa.</p>

    <header>
      <p class="eyebrow">Phase 1 — Socle technique</p>
      <h1>Dashboard opérateur — socle</h1>
      <p class="lead">
        Cette page vérifie uniquement que le dashboard joint l’API Laravel.
        Aucun indicateur métier, aucune mesure réelle et aucune donnée opérateur ne sont affichés.
      </p>
    </header>

    <section class="card" aria-live="polite">
      <div class="card-head">
        <h2>État de l’API</h2>
        <button type="button" @click="loadHealth">Actualiser</button>
      </div>

      <p v-if="loading">Interrogation de GET /api/v1/health…</p>
      <p v-else-if="errorMessage" class="error">{{ errorMessage }}</p>
      <dl v-else-if="health">
        <div>
          <dt>Statut</dt>
          <dd>{{ health.status }}</dd>
        </div>
        <div>
          <dt>Service</dt>
          <dd>{{ health.service }}</dd>
        </div>
        <div>
          <dt>Version</dt>
          <dd>{{ health.version }}</dd>
        </div>
        <div>
          <dt>Base PostgreSQL</dt>
          <dd>{{ health.database }}</dd>
        </div>
        <div>
          <dt>PostGIS</dt>
          <dd>{{ health.postgis }}</dd>
        </div>
        <div>
          <dt>Mode démonstration</dt>
          <dd>{{ demoMode ? 'oui' : 'non' }}</dd>
        </div>
        <div>
          <dt>Identifiant de requête</dt>
          <dd>{{ requestId }}</dd>
        </div>
      </dl>
    </section>
  </main>
</template>

<style scoped>
.page {
  max-width: 760px;
  margin: 0 auto;
  padding: 32px 20px 48px;
  font-family: Georgia, 'Times New Roman', serif;
  color: #1b2430;
}

.banner {
  margin: 0 0 24px;
  padding: 12px 14px;
  background: #fff4d6;
  border: 1px solid #e0c36a;
  border-radius: 8px;
  font-family: Arial, sans-serif;
  font-size: 0.95rem;
}

.eyebrow {
  margin: 0;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  font-family: Arial, sans-serif;
  font-size: 0.75rem;
  color: #5b6775;
}

h1 {
  margin: 8px 0 12px;
  font-size: 2rem;
}

.lead {
  margin: 0 0 24px;
  line-height: 1.5;
}

.card {
  padding: 20px;
  border: 1px solid #d5dde6;
  border-radius: 12px;
  background: #f8fafc;
}

.card-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  margin-bottom: 16px;
}

h2 {
  margin: 0;
  font-size: 1.2rem;
}

button {
  border: 0;
  border-radius: 8px;
  padding: 8px 12px;
  background: #0f4c81;
  color: white;
  cursor: pointer;
}

dl {
  display: grid;
  gap: 10px;
  margin: 0;
}

dl div {
  display: grid;
  grid-template-columns: 180px 1fr;
  gap: 8px;
}

dt {
  font-family: Arial, sans-serif;
  color: #5b6775;
}

dd {
  margin: 0;
  font-family: Arial, sans-serif;
}

.error {
  color: #9b1c1c;
}
</style>
