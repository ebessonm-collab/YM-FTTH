<script setup lang="ts">
withDefaults(
  defineProps<{
    simulated?: boolean
  }>(),
  { simulated: false },
)
</script>

<template>
  <p v-if="simulated" class="banner simulation" data-testid="simulation-banner">
    Simulation — données fictives
  </p>
  <p class="banner zone" data-testid="zone-notice">
    Zone déclarée dans le profil — ce n'est pas une localisation physique vérifiée.
  </p>
  <p class="banner disclaimer" data-testid="alert-disclaimer">
    Une alerte est un signal à qualifier, pas un incident confirmé.
  </p>
  <p class="banner thresholds" data-testid="threshold-notice">
    Les seuils affichés sont expérimentaux. Ce ne sont pas des valeurs officielles de Moov Africa.
  </p>
  <p class="banner timezone" data-testid="timezone-notice">
    Les dates sont affichées en heure d'Abidjan (UTC).
  </p>
</template>

<style scoped>
.banner {
  margin: 0 0 12px;
  padding: 12px 14px;
  border-radius: 8px;
  font-family: Arial, sans-serif;
  font-size: 0.95rem;
}
.simulation {
  background: #fff4d6;
  border: 1px solid #e0c36a;
}
.zone,
.disclaimer,
.thresholds,
.timezone {
  background: #eef4fb;
  border: 1px solid #c5d4e6;
}
</style>
