# Suivi des fonctionnalités — Moov Connect AI

**Dernière mise à jour :** Phase 0, 30 décembre 2026  
**Règle :** une fonctionnalité n'est « terminée » qu'après test. Aucune fonctionnalité applicative n'est terminée à ce stade.

Légende : `terminée` · `en cours` · `non commencée` · `cadrée`

## Phase 0 — Cadrage et initialisation

| Élément | État | Preuve |
| --- | --- | --- |
| Dépôt Git | terminée | Dépôt `ebessonm-collab/YM-FTTH`, base `main` |
| Dossier de lancement versionné | terminée | [00-dossier-de-lancement.md](00-dossier-de-lancement.md) |
| Arborescence du monorepo | terminée | README racine et README de dossiers |
| Environnements documentés | terminée | [02-environnements.md](02-environnements.md) |
| Architecture rédigée | terminée | [01-architecture.md](01-architecture.md) |
| Conventions | terminée | [03-conventions.md](03-conventions.md) |
| Premiers contrats API | cadrée | [04-contrats-api.md](04-contrats-api.md), non implémentés |
| Ambiguïtés et risques | terminée | [05-ambiguites-et-risques.md](05-ambiguites-et-risques.md) |
| Docker Compose PostgreSQL + PostGIS | cadrée | Fichiers présents dans `infra/`, démarrage à vérifier sur le poste Windows |
| Squelettes Laravel, Flutter, Vue.js | non commencée | Phase 1 |

## Phase 1 — Socle technique

| Élément | État |
| --- | --- |
| Installer Laravel | non commencée |
| Installer Flutter | non commencée |
| Initialiser Vue.js | non commencée |
| Configurer PostgreSQL et PostGIS avec l'API | non commencée |
| Migrations initiales | non commencée |
| Environnements des composants | non commencée |
| `GET /api/v1/health` | non commencée |
| Les composants communiquent | non commencée |

## Phase 2 — Authentification et utilisateurs

| Élément | État |
| --- | --- |
| Inscription | non commencée |
| Connexion et déconnexion | non commencée |
| Réinitialisation du mot de passe | non commencée |
| Rôles et permissions | non commencée |
| Protection des routes | non commencée |
| Profil, appareils, consentement | non commencée |
| Comptes de démonstration distincts | non commencée |

## Phase 3 — Mesures réseau

| Élément | État |
| --- | --- |
| Serveur de mesure | non commencée |
| Sessions de test | non commencée |
| Mesures depuis le téléphone | non commencée |
| Enregistrement des résultats | non commencée |
| Historique abonné | non commencée |

## Phase 4 — Diagnostic intelligent

| Élément | État |
| --- | --- |
| Règles explicables | non commencée |
| Hypothèses et confiance | non commencée |
| Recommandations | non commencée |
| Seuils configurables | non commencée |

## Phase 5 — Signalements

| Élément | État |
| --- | --- |
| Création | non commencée |
| Qualification | non commencée |
| Suivi et statuts | non commencée |
| Historique | non commencée |
| Notifications in-app | non commencée |

## Phase 6 — Corrélation collective

| Élément | État |
| --- | --- |
| Regroupement par zone et période | non commencée |
| Comptage d'abonnés distincts | non commencée |
| Contrôle des serveurs de mesure | non commencée |
| Génération d'alertes | non commencée |

## Phase 7 — Dashboard opérateur

| Élément | État |
| --- | --- |
| Indicateurs | non commencée |
| Cartographie | non commencée |
| Alertes | non commencée |
| Incidents | non commencée |
| Analyses | non commencée |
| Consultation des signalements par le support | non commencée |

## Phase 8 — IA avancée

| Élément | État |
| --- | --- |
| Analyse statistique | non commencée |
| Détection d'anomalies | non commencée |
| Prédictions expérimentales | non commencée |
| Assistant conversationnel | non commencée |
| Évaluation des performances | non commencée |

## Phase 9 — Intégration et validation

| Élément | État |
| --- | --- |
| Tests fonctionnels | non commencée |
| Tests de sécurité | non commencée |
| Tests d'intégration | non commencée |
| Scénario de démonstration de bout en bout | non commencée |
| Documentation finale | non commencée |
| Rapport des limites | non commencée |

## Fonctionnalités transverses

| Élément | État |
| --- | --- |
| Jeux de données synthétiques identifiés | non commencée |
| Journal d'audit | non commencée |
| Limitation du nombre de requêtes | non commencée |
| Sauvegardes de base | non commencée |
