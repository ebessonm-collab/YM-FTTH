<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { canReadAlerts } from '../auth/alertAccess'
import { fetchHealth, type HealthData } from '../api/health'
import { fetchDiagnosis, type DiagnosisData } from '../api/diagnosis'
import {
  assignReportZone,
  fetchOperatorReports,
  fetchOperatorTests,
  fetchReport,
  qualifyReport,
  type OperatorReport,
  type OperatorTest,
} from '../api/reports'
import { getCurrentUser, logout } from '../auth/session'

const router = useRouter()
const user = getCurrentUser()
const loading = ref(true)
const errorMessage = ref('')
const health = ref<HealthData | null>(null)
const requestId = ref('')
const demoMode = ref(true)
const sessionId = ref('')
const diagnosisLoading = ref(false)
const diagnosisError = ref('')
const diagnosis = ref<DiagnosisData | null>(null)
const canReadDiagnosis = Boolean(
  user?.permissions.includes('diagnosis.read.zone') ||
  user?.permissions.includes('diagnosis.read.all') ||
  user?.roles.includes('administrator'),
)
const canReadReports = Boolean(
  user?.permissions.includes('reports.read.zone') ||
  user?.permissions.includes('reports.read.all'),
)
const canQualify = Boolean(user?.permissions.includes('reports.qualify'))
const canReadAllReports = Boolean(user?.permissions.includes('reports.read.all'))
const canSeeAlerts = canReadAlerts(user)
const reports = ref<OperatorReport[]>([])
const unassignedReports = ref<OperatorReport[]>([])
const selectedReport = ref<OperatorReport | null>(null)
const reportError = ref('')
const operatorTests = ref<OperatorTest[]>([])
const qualifyStatus = ref('en_cours_analyse')
const qualifyCategory = ref('wifi')
const assignZoneId = ref('')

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

async function signOut(): Promise<void> {
  await logout()
  await router.push({ name: 'login' })
}

async function loadDiagnosis(): Promise<void> {
  diagnosisLoading.value = true
  diagnosisError.value = ''
  diagnosis.value = null
  try {
    const payload = await fetchDiagnosis(sessionId.value.trim())
    diagnosis.value = payload.data
  } catch (error) {
    diagnosisError.value =
      error instanceof Error ? error.message : 'Impossible de lire le diagnostic.'
  } finally {
    diagnosisLoading.value = false
  }
}

async function loadReports(): Promise<void> {
  if (!canReadReports) {
    return
  }
  reportError.value = ''
  try {
    reports.value = (await fetchOperatorReports()).data
    if (canReadAllReports) {
      unassignedReports.value = (await fetchOperatorReports(true)).data
    }
    operatorTests.value = (await fetchOperatorTests()).data
  } catch (error) {
    reportError.value =
      error instanceof Error ? error.message : 'Impossible de lire les signalements.'
  }
}

async function openReport(id: string): Promise<void> {
  try {
    selectedReport.value = (await fetchReport(id)).data
  } catch (error) {
    reportError.value =
      error instanceof Error ? error.message : 'Signalement introuvable.'
  }
}

async function submitQualification(): Promise<void> {
  if (!selectedReport.value || !canQualify) {
    return
  }
  selectedReport.value = (
    await qualifyReport(selectedReport.value.id, {
      status: qualifyStatus.value,
      qualified_category: qualifyCategory.value,
    })
  ).data
  await loadReports()
}

async function submitAssignZone(): Promise<void> {
  if (!selectedReport.value || !canReadAllReports || assignZoneId.value.trim() === '') {
    return
  }
  selectedReport.value = (
    await assignReportZone(selectedReport.value.id, assignZoneId.value.trim())
  ).data
  await loadReports()
}

onMounted(() => {
  void loadHealth()
  void loadReports()
})
</script>

<template>
  <main class="page">
    <p class="banner">Données de démonstration / simulation — prototype Moov Connect AI, sans intégration aux systèmes de Moov Africa.</p>

    <header class="header">
      <div>
        <p class="eyebrow">Phase 6 — signalements, diagnostics et alertes</p>
        <h1>Dashboard opérateur</h1>
      </div>
      <button type="button" class="secondary" @click="signOut">Déconnexion</button>
    </header>

    <section class="card" v-if="user">
      <h2>Session</h2>
      <p>{{ user.name }} — {{ user.email }}</p>
      <p>Rôles : {{ user.roles.join(', ') }}</p>
      <p v-if="user.is_simulated">Compte de démonstration simulé, distinct d’un compte réel.</p>
      <p>Mode d’authentification : cookie de session Sanctum, sans stockage local du jeton.</p>
    </section>

    <section class="card">
      <h2>Indicateurs de mesure</h2>
      <p>Perte de paquets : non disponible. Elle n’est jamais déduite des échanges HTTP/TCP.</p>
      <p>Variation du temps de réponse HTTP : indicateur complémentaire. Ce n’est pas un jitter réseau au sens strict.</p>
      <p>SSID et BSSID : non collectés.</p>
    </section>

    <section class="card" v-if="canReadDiagnosis">
      <h2>Diagnostic d’un test</h2>
      <p>Consultation en lecture seule. Une hypothèse n’est pas une panne confirmée.</p>
      <label>
        Identifiant de session
        <input v-model="sessionId" type="text" placeholder="UUID de la session de test" />
      </label>
      <button type="button" :disabled="diagnosisLoading || sessionId.trim() === ''" @click="loadDiagnosis">
        Afficher le diagnostic
      </button>
      <p v-if="diagnosisLoading">Lecture du diagnostic…</p>
      <p v-else-if="diagnosisError" class="error">{{ diagnosisError }}</p>
      <div v-else-if="diagnosis" class="diagnosis">
        <p><strong>Conclusion :</strong> {{ diagnosis.conclusion_label }}</p>
        <p><strong>Statut :</strong> {{ diagnosis.diagnostic_status }}</p>
        <p><strong>Confiance :</strong> {{ diagnosis.confidence }}</p>
        <p><strong>Perte de paquets :</strong> {{ diagnosis.packet_loss_label }}</p>
        <p v-if="diagnosis.hypotheses.length"><strong>Hypothèses</strong></p>
        <ul>
          <li v-for="item in diagnosis.hypotheses" :key="item.code">
            {{ item.label }} ({{ item.confidence }})
          </li>
        </ul>
        <p v-if="diagnosis.limitations.length"><strong>Limitations</strong></p>
        <ul>
          <li v-for="item in diagnosis.limitations" :key="item.code">{{ item.label }}</li>
        </ul>
        <p v-if="diagnosis.recommendations.length"><strong>Recommandations</strong></p>
        <ul>
          <li v-for="item in diagnosis.recommendations" :key="item.code">{{ item.body }}</li>
        </ul>
        <p class="disclaimer">{{ diagnosis.disclaimer }}</p>
      </div>
    </section>

    <section class="card" v-if="canSeeAlerts">
      <h2>Alertes candidates</h2>
      <p>Une alerte est un signal à qualifier, pas un incident confirmé.</p>
      <p>Zone déclarée dans le profil — ce n'est pas une localisation physique vérifiée.</p>
      <RouterLink to="/alerts">Ouvrir la liste des alertes</RouterLink>
    </section>

    <section class="card" v-if="canReadReports">
      <h2>Signalements de la zone</h2>
      <p>Un signalement est une déclaration d’abonné. Ce n’est pas une panne confirmée.</p>
      <p v-if="reportError" class="error">{{ reportError }}</p>
      <ul>
        <li v-for="item in reports" :key="item.id">
          <button type="button" class="secondary" @click="openReport(item.id)">
            {{ item.status }} — {{ item.category }}
          </button>
        </li>
      </ul>
      <div v-if="canReadAllReports">
        <h3>File des non affectés</h3>
        <ul>
          <li v-for="item in unassignedReports" :key="item.id">
            <button type="button" class="secondary" @click="openReport(item.id)">
              {{ item.status }} — non affecté
            </button>
          </li>
        </ul>
      </div>
      <div v-if="selectedReport" class="diagnosis">
        <p>{{ selectedReport.disclaimer }}</p>
        <p>{{ selectedReport.description }}</p>
        <p>Statut : {{ selectedReport.status }}</p>
        <p v-if="selectedReport.diagnosis_snapshot">Diagnostic associé conservé comme hypothèse.</p>
        <div v-if="canQualify">
          <label>
            Nouveau statut
            <select v-model="qualifyStatus">
              <option value="en_cours_analyse">en_cours_analyse</option>
              <option value="en_investigation">en_investigation</option>
              <option value="resolu">resolu</option>
              <option value="rejete">rejete</option>
              <option value="cloture">cloture</option>
            </select>
          </label>
          <label>
            Catégorie qualifiée
            <select v-model="qualifyCategory">
              <option value="debit_faible">debit_faible</option>
              <option value="latence">latence</option>
              <option value="wifi">wifi</option>
              <option value="coupures_ressenties">coupures_ressenties</option>
              <option value="autre">autre</option>
            </select>
          </label>
          <button type="button" @click="submitQualification">Enregistrer la qualification</button>
        </div>
        <p v-else>Lecture seule pour ce rôle.</p>
        <div v-if="canReadAllReports && selectedReport.zone_assignment === 'non_affecte'">
          <label>
            Affecter une zone
            <input v-model="assignZoneId" type="text" placeholder="UUID de zone" />
          </label>
          <button type="button" @click="submitAssignZone">Affecter</button>
        </div>
      </div>
    </section>

    <section class="card" v-if="canReadReports">
      <h2>Liste opérateur des tests</h2>
      <p>Aucun nom ni e-mail n’est affiché. Perte de paquets : non disponible.</p>
      <ul>
        <li v-for="item in operatorTests" :key="item.id">
          {{ item.id }} — {{ item.status }} — {{ item.conclusion_code ?? 'sans diagnostic' }} —
          {{ item.packet_loss_label }}
        </li>
      </ul>
    </section>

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
.header {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  align-items: start;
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
.card-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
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
label {
  display: grid;
  gap: 6px;
  margin: 12px 0;
  font-family: Arial, sans-serif;
}
input {
  padding: 8px;
  border: 1px solid #d5dde6;
  border-radius: 8px;
}
.diagnosis {
  margin-top: 12px;
  font-family: Arial, sans-serif;
}
.disclaimer {
  color: #5b6775;
}
</style>
