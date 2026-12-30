# Modules fonctionnels et dépendances — Moov Connect AI

**Phase :** 0 — Cadrage, complété pour le [prompt de lancement](00b-prompt-de-lancement.md)

## 1. Modules fonctionnels

| Module | Public | Rôle | Phase principale |
| --- | --- | --- | --- |
| Identity | Abonné, équipes | Inscription, connexion, sessions, consentement | 2 |
| Access | Tous | Rôles, permissions, politiques | 2 |
| Profile | Abonné | Profil, appareils, zone choisie ou autorisée | 2 |
| Measurement | Abonné | Sessions de test, serveurs, réception des résultats | 3 |
| Diagnosis | Abonné | Règles explicables, hypothèses, confiance, recommandations | 4 |
| Reports | Abonné, support | Signalements, commentaires, pièces jointes, statuts | 5 |
| Notifications | Abonné | Notifications in-app d'abord | 5 |
| Correlation | Analyste | Regroupement spatio-temporel, génération d'alertes | 6 |
| Incidents | Analyste, superviseur | Qualification, affectation, historique | 6 et 7 |
| Operator | Équipes | Vue générale, carte, analyses | 7 |
| Assistant | Abonné | Conversations, garde-fous | 8 |
| Admin | Administrateur | Utilisateurs, zones, paramètres, serveurs, audit | 2 et suivantes |
| Audit | Administrateur | Journal des actions sensibles | 2 et suivantes |
| Analytics Python | Interne | Statistiques, anomalies, prédiction expérimentale | 6 à 8 |
| Serveur de mesure | Téléphone | Réception directe des tests de connectivité | 3 |

Les dossiers Laravel correspondants existent déjà en Phase 1, sans logique métier.

## 2. Dépendances techniques

```mermaid
flowchart TB
  Identity --> Access
  Profile --> Identity
  Measurement --> Identity
  Measurement --> ServeurMesure["Serveur de mesure"]
  Diagnosis --> Measurement
  Reports --> Identity
  Reports --> Diagnosis
  Notifications --> Reports
  Notifications --> Incidents
  Correlation --> Diagnosis
  Correlation --> PostGIS["PostgreSQL + PostGIS"]
  Correlation --> Analytics["Moteur Python"]
  Incidents --> Correlation
  Incidents --> Reports
  Operator --> Correlation
  Operator --> Incidents
  Operator --> Reports
  Admin --> Access
  Admin --> Audit
  Assistant --> Diagnosis
  Assistant --> Reports
```

## 3. Dépendances entre composants

| De | Vers | Nature | Phase où le flux devient réel |
| --- | --- | --- | --- |
| Flutter | API Laravel | HTTPS JSON | 1 pour la santé, 2+ pour le métier |
| Vue.js | API Laravel | HTTPS JSON, CORS local | 1 pour la santé, 7 pour le métier |
| Laravel | PostgreSQL + PostGIS | SQL | 1 |
| Flutter | Serveur de mesure | Trafic de test direct | 3 |
| Laravel | Python | Jobs internes | 6 à 8 |

Le dashboard et le mobile n'accèdent pas à PostgreSQL, ni au moteur Python.

## 4. Ordre imposé par les dépendances

1. Socle : API, base, clients qui lisent la santé.
2. Identité et accès, sinon aucune donnée métier ne peut être protégée correctement.
3. Mesure, sinon le diagnostic n'a pas d'observation.
4. Diagnostic, sinon le signalement n'a pas de contexte.
5. Signalement et notifications.
6. Corrélation, qui a besoin de diagnostics géolocalisés par zone.
7. Dashboard métier, qui a besoin d'alertes et d'incidents.
8. IA avancée, qui a besoin d'historique.
9. Intégration et démonstration.
