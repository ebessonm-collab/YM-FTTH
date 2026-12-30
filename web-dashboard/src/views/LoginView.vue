<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { login } from '../auth/session'

const router = useRouter()
const email = ref('')
const password = ref('')
const loading = ref(false)
const errorMessage = ref('')

async function submit(): Promise<void> {
  loading.value = true
  errorMessage.value = ''

  try {
    await login(email.value, password.value)
    await router.push({ name: 'home' })
  } catch (error) {
    errorMessage.value = error instanceof Error ? error.message : 'Connexion impossible.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <main class="page">
    <p class="banner">
      Données de démonstration / simulation — prototype Moov Connect AI, sans intégration aux systèmes de Moov Africa.
    </p>
    <h1>Connexion dashboard</h1>
    <p class="lead">
      Authentification par cookies de session Sanctum. Aucun jeton n’est stocké dans le navigateur.
    </p>
    <form class="card" @submit.prevent="submit">
      <label>
        Adresse e-mail
        <input v-model="email" type="email" autocomplete="username" required />
      </label>
      <label>
        Mot de passe
        <input v-model="password" type="password" autocomplete="current-password" required />
      </label>
      <p v-if="errorMessage" class="error">{{ errorMessage }}</p>
      <button type="submit" :disabled="loading">{{ loading ? 'Connexion…' : 'Se connecter' }}</button>
    </form>
  </main>
</template>

<style scoped>
.page {
  max-width: 520px;
  margin: 0 auto;
  padding: 32px 20px 48px;
  font-family: Georgia, 'Times New Roman', serif;
}
.banner {
  margin: 0 0 24px;
  padding: 12px 14px;
  background: #fff4d6;
  border: 1px solid #e0c36a;
  border-radius: 8px;
  font-family: Arial, sans-serif;
}
.lead {
  line-height: 1.5;
}
.card {
  display: grid;
  gap: 12px;
  padding: 20px;
  border: 1px solid #d5dde6;
  border-radius: 12px;
  background: #f8fafc;
}
label {
  display: grid;
  gap: 6px;
  font-family: Arial, sans-serif;
}
input {
  padding: 8px 10px;
  border: 1px solid #c5d0dc;
  border-radius: 8px;
}
button {
  border: 0;
  border-radius: 8px;
  padding: 10px 12px;
  background: #0f4c81;
  color: white;
  cursor: pointer;
}
.error {
  color: #9b1c1c;
  font-family: Arial, sans-serif;
}
</style>
