<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { describeApiError } from '../api/client'
import {
  confirmOperatorAlert,
  fetchOperatorAlert,
  rejectOperatorAlert,
  type AlertDetail,
} from '../api/alerts'
import {
  episodeLabel,
  evidenceLabel,
  formatAbidjanDate,
  formatCount,
  formatEvidenceValue,
  formatExclusions,
  formatRatio,
  observationLabel,
  reasonLabel,
  statusLabel,
} from '../alerts/labels'
import {
  evidenceEmptyMessage,
  formatEventLine,
  selectEvidenceForLatestObservation,
} from '../alerts/evidence'
import AlertNotices from '../components/AlertNotices.vue'
import { canConfirmAlerts, canReadAlerts, canRejectAlerts } from '../auth/alertAccess'
import { getCurrentUser, logout } from '../auth/session'

const route = useRoute()
const router = useRouter()
const user = getCurrentUser()
const alert = ref<AlertDetail | null>(null)
const loading = ref(true)
const errorMessage = ref('')
const actionError = ref('')
const actionMessage = ref('')
const reason = ref('')
const comment = ref('')
const submitting = ref(false)

const canConfirm = computed(
  () => canConfirmAlerts(user) && alert.value?.status === 'a_qualifier',
)
const canReject = computed(
  () => canRejectAlerts(user) && alert.value?.status === 'a_qualifier',
)
const canQualify = computed(() => canConfirm.value || canReject.value)
const isSimulated = computed(() => alert.value?.is_simulated === true)

const evidenceSelection = computed(() => {
  if (!alert.value) {
    return { status: 'empty' as const }
  }
  return selectEvidenceForLatestObservation(
    alert.value.evidence,
    alert.value.observations,
    alert.value.last_observed_at,
  )
})

const evidenceRows = computed(() => {
  const payload =
    evidenceSelection.value.status === 'selected' ? evidenceSelection.value.evidence.payload : {}
  const keys = [
    'sample_size',
    'distinct_subscribers',
    'abnormal_ratio',
    'technical_signal_count',
    'report_signal_count',
    'config_version',
    'engine_version',
    'window_started_at',
    'window_ended_at',
    'zone_limit',
  ]
  return keys
    .filter((key) => payload[key] !== undefined)
    .map((key) => ({
      key,
      label: evidenceLabel(key),
      value: formatEvidenceValue(key, payload[key]),
    }))
})

const exclusionLabels = computed(() => formatExclusions(alert.value?.exclusions))

async function loadAlert(): Promise<void> {
  if (!canReadAlerts(user)) {
    loading.value = false
    errorMessage.value = 'Erreur 403 — Accès interdit.'
    return
  }

  loading.value = true
  errorMessage.value = ''
  try {
    alert.value = (await fetchOperatorAlert(String(route.params.id))).data
  } catch (error) {
    alert.value = null
    errorMessage.value = describeApiError(error, 'Impossible de lire cette alerte.')
  } finally {
    loading.value = false
  }
}

async function confirmAlert(): Promise<void> {
  if (!alert.value || !canConfirm.value) {
    return
  }
  submitting.value = true
  actionError.value = ''
  actionMessage.value = ''
  try {
    alert.value = (await confirmOperatorAlert(alert.value.id, comment.value)).data
    actionMessage.value = 'Alerte confirmée. Aucun incident n’a été créé.'
  } catch (error) {
    actionError.value = describeApiError(error, 'La confirmation a échoué.')
  } finally {
    submitting.value = false
  }
}

async function rejectAlert(): Promise<void> {
  if (!alert.value || !canReject.value) {
    return
  }
  if (reason.value.trim() === '') {
    actionError.value = 'Le motif de rejet est obligatoire.'
    return
  }
  submitting.value = true
  actionError.value = ''
  actionMessage.value = ''
  try {
    alert.value = (await rejectOperatorAlert(alert.value.id, reason.value, comment.value)).data
    actionMessage.value = 'Alerte rejetée. Aucun incident n’a été créé.'
  } catch (error) {
    actionError.value = describeApiError(error, 'Le rejet a échoué.')
  } finally {
    submitting.value = false
  }
}

async function signOut(): Promise<void> {
  await logout()
  await router.push({ name: 'login' })
}

onMounted(() => {
  void loadAlert()
})
</script>

<template>
  <main class="page">
    <AlertNotices :simulated="isSimulated" />

    <header class="header">
      <div>
        <p class="eyebrow">Phase 6 — détail d’alerte</p>
        <h1>Détail de l’alerte</h1>
      </div>
      <div class="actions">
        <RouterLink class="link" to="/alerts">Retour à la liste</RouterLink>
        <button type="button" class="secondary" @click="signOut">Déconnexion</button>
      </div>
    </header>

    <p v-if="loading">Lecture de l’alerte…</p>
    <p v-else-if="errorMessage" class="error">{{ errorMessage }}</p>

    <template v-else-if="alert">
      <section class="card">
        <h2>État</h2>
        <dl>
          <div>
            <dt>Zone</dt>
            <dd>{{ alert.zone_code ?? alert.zone_id ?? 'zone inconnue' }}</dd>
          </div>
          <div>
            <dt>Provenance de zone</dt>
            <dd>{{ alert.zone_limit_label }}</dd>
          </div>
          <div>
            <dt>Épisode</dt>
            <dd>{{ episodeLabel(alert.episode_state) }}</dd>
          </div>
          <div>
            <dt>Observation</dt>
            <dd>{{ observationLabel(alert.observation_state) }}</dd>
          </div>
          <div>
            <dt>Qualification</dt>
            <dd>{{ statusLabel(alert.status) }}</dd>
          </div>
          <div>
            <dt>Abonnés évalués</dt>
            <dd>{{ formatCount(alert.sample_size) }}</dd>
          </div>
          <div>
            <dt>Abonnés en anomalie</dt>
            <dd>{{ formatCount(alert.distinct_subscribers) }}</dd>
          </div>
          <div>
            <dt>Proportion anormale</dt>
            <dd>{{ formatRatio(alert.abnormal_ratio) }}</dd>
          </div>
          <div>
            <dt>Version de configuration</dt>
            <dd>{{ alert.config_version ?? 'non disponible' }}</dd>
          </div>
          <div>
            <dt>Dernière observation</dt>
            <dd>{{ formatAbidjanDate(alert.last_observed_at) }}</dd>
          </div>
        </dl>
      </section>

      <section class="card">
        <h2>Preuves agrégées</h2>
        <p>Uniquement des totaux de zone. Aucune identité d’abonné n’est affichée.</p>
        <ul v-if="evidenceRows.length">
          <li v-for="row in evidenceRows" :key="row.key">{{ row.label }} : {{ row.value }}</li>
        </ul>
        <p v-else>{{ evidenceEmptyMessage(evidenceSelection) }}</p>
        <p v-if="alert.reasons.length">
          Raisons : {{ alert.reasons.map((item) => reasonLabel(item)).join(', ') }}
        </p>
        <p v-if="exclusionLabels.length">Exclusions : {{ exclusionLabels.join(', ') }}</p>
      </section>

      <section class="card">
        <h2>Observations</h2>
        <ul>
          <li v-for="item in alert.observations" :key="item.observed_at ?? 'obs'">
            {{ formatAbidjanDate(item.observed_at) }} —
            {{ formatCount(item.sample_size) }} abonnés évalués —
            {{ formatCount(item.distinct_subscribers) }} abonnés en anomalie —
            {{ formatRatio(item.abnormal_ratio) }} —
            {{ item.candidate ? 'observation positive' : 'observation négative' }}
          </li>
        </ul>
      </section>

      <section class="card">
        <h2>Journal des événements</h2>
        <ul>
          <li v-for="item in alert.events" :key="`${item.event_type}-${item.created_at}`">
            {{ formatEventLine(item) }}
          </li>
        </ul>
      </section>

      <section class="card" v-if="alert.comments.length">
        <h2>Commentaires opérateur</h2>
        <ul>
          <li v-for="item in alert.comments" :key="item.id">{{ item.body }}</li>
        </ul>
      </section>

      <section class="card" data-testid="qualification-panel">
        <h2>Qualification humaine</h2>
        <p v-if="!canQualify">Lecture seule pour ce rôle. Aucune action de qualification n’est proposée.</p>
        <div v-else>
          <label>
            Commentaire facultatif
            <textarea v-model="comment" rows="2"></textarea>
          </label>
          <label v-if="canReject">
            Motif de rejet
            <textarea v-model="reason" rows="2" data-testid="reject-reason"></textarea>
          </label>
          <div class="actions">
            <button
              v-if="canConfirm"
              type="button"
              data-testid="confirm-alert"
              :disabled="submitting"
              @click="confirmAlert"
            >
              Confirmer
            </button>
            <button
              v-if="canReject"
              type="button"
              class="danger"
              data-testid="reject-alert"
              :disabled="submitting"
              @click="rejectAlert"
            >
              Rejeter
            </button>
          </div>
        </div>
        <p v-if="actionError" class="error" data-testid="action-error">{{ actionError }}</p>
        <p v-if="actionMessage">{{ actionMessage }}</p>
      </section>
    </template>
  </main>
</template>

<style scoped>
.page {
  max-width: 860px;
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
h2 {
  margin: 0 0 8px;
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
.secondary {
  background: #5b6775;
}
.danger {
  background: #9b1c1c;
}
.link {
  font-family: Arial, sans-serif;
  color: #0f4c81;
}
dl {
  display: grid;
  gap: 10px;
  margin: 0 0 12px;
}
dl div {
  display: grid;
  grid-template-columns: 220px 1fr;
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
label {
  display: grid;
  gap: 6px;
  margin: 12px 0;
  font-family: Arial, sans-serif;
}
textarea {
  padding: 8px;
  border: 1px solid #d5dde6;
  border-radius: 8px;
}
.error {
  color: #9b1c1c;
}
</style>
