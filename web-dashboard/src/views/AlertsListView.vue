<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { describeApiError } from '../api/client'
import { fetchOperatorAlerts, type AlertListItem } from '../api/alerts'
import {
  episodeLabel,
  formatAbidjanDate,
  formatCount,
  formatRatio,
  observationLabel,
  statusLabel,
} from '../alerts/labels'
import AlertNotices from '../components/AlertNotices.vue'
import { canReadAlerts } from '../auth/alertAccess'
import { getCurrentUser, logout } from '../auth/session'

const router = useRouter()
const user = getCurrentUser()
const alerts = ref<AlertListItem[]>([])
const loading = ref(true)
const errorMessage = ref('')
const statusFilter = ref('')

async function loadAlerts(): Promise<void> {
  if (!canReadAlerts(user)) {
    loading.value = false
    errorMessage.value = 'Erreur 403 — Accès interdit.'
    return
  }

  loading.value = true
  errorMessage.value = ''
  try {
    alerts.value = (await fetchOperatorAlerts(statusFilter.value)).data
  } catch (error) {
    alerts.value = []
    errorMessage.value = describeApiError(error, 'Impossible de lire les alertes.')
  } finally {
    loading.value = false
  }
}

async function signOut(): Promise<void> {
  await logout()
  await router.push({ name: 'login' })
}

onMounted(() => {
  void loadAlerts()
})
</script>

<template>
  <main class="page">
    <AlertNotices :simulated="false" />

    <header class="header">
      <div>
        <p class="eyebrow">Phase 6 — alertes candidates</p>
        <h1>Alertes de zone</h1>
      </div>
      <div class="actions">
        <RouterLink class="link" to="/">Retour au dashboard</RouterLink>
        <button type="button" class="secondary" @click="signOut">Déconnexion</button>
      </div>
    </header>

    <section class="card">
      <label>
        Filtrer par statut de qualification
        <select v-model="statusFilter" data-testid="status-filter" @change="loadAlerts">
          <option value="">Tous</option>
          <option value="a_qualifier">À qualifier</option>
          <option value="confirmee">Confirmée</option>
          <option value="rejetee">Rejetée</option>
        </select>
      </label>
      <button type="button" @click="loadAlerts">Actualiser</button>
    </section>

    <section class="card" aria-live="polite">
      <p v-if="loading">Lecture des alertes…</p>
      <p v-else-if="errorMessage" class="error">{{ errorMessage }}</p>
      <p v-else-if="alerts.length === 0">Aucune alerte visible pour ce périmètre.</p>
      <table v-else data-testid="alerts-table">
        <thead>
          <tr>
            <th>Zone</th>
            <th>Épisode</th>
            <th>Observation</th>
            <th>Qualification</th>
            <th>Abonnés évalués</th>
            <th>Abonnés en anomalie</th>
            <th>Proportion anormale</th>
            <th>Fenêtre</th>
            <th>Dernière observation</th>
            <th>Config</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in alerts" :key="item.id" :data-testid="`alert-row-${item.id}`">
            <td>
              <RouterLink :to="`/alerts/${item.id}`">{{ item.zone_code ?? item.zone_id ?? 'zone inconnue' }}</RouterLink>
              <span
                v-if="item.is_simulated === true"
                class="sim-tag"
                data-testid="simulation-label"
              >
                Simulation — données fictives
              </span>
            </td>
            <td>{{ episodeLabel(item.episode_state) }}</td>
            <td>{{ observationLabel(item.observation_state) }}</td>
            <td>{{ statusLabel(item.status) }}</td>
            <td>{{ formatCount(item.sample_size) }}</td>
            <td>{{ formatCount(item.distinct_subscribers) }}</td>
            <td>{{ formatRatio(item.abnormal_ratio) }}</td>
            <td>{{ formatAbidjanDate(item.window_started_at) }}</td>
            <td>{{ formatAbidjanDate(item.last_observed_at) }}</td>
            <td>{{ item.config_version ?? 'non disponible' }}</td>
          </tr>
        </tbody>
      </table>
    </section>
  </main>
</template>

<style scoped>
.page {
  max-width: 1200px;
  margin: 0 auto;
  padding: 32px 20px 48px;
  font-family: Georgia, 'Times New Roman', serif;
  color: #1b2430;
}
.header {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  align-items: start;
  margin-bottom: 16px;
}
.actions {
  display: flex;
  gap: 12px;
  align-items: center;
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
.card {
  padding: 20px;
  border: 1px solid #d5dde6;
  border-radius: 12px;
  background: #f8fafc;
  margin-bottom: 16px;
}
button {
  border: 0;
  border-radius: 8px;
  padding: 8px 12px;
  background: #0f4c81;
  color: white;
  cursor: pointer;
}
.secondary {
  background: #5b6775;
}
.link {
  font-family: Arial, sans-serif;
  color: #0f4c81;
}
label {
  display: grid;
  gap: 6px;
  margin: 0 0 12px;
  font-family: Arial, sans-serif;
}
select {
  padding: 8px;
  border: 1px solid #d5dde6;
  border-radius: 8px;
}
table {
  width: 100%;
  border-collapse: collapse;
  font-family: Arial, sans-serif;
  font-size: 0.92rem;
}
th,
td {
  border-bottom: 1px solid #d5dde6;
  padding: 8px 6px;
  text-align: left;
  vertical-align: top;
}
.sim-tag {
  display: block;
  margin-top: 4px;
  color: #8a5a00;
  font-size: 0.8rem;
}
.error {
  color: #9b1c1c;
}
</style>
