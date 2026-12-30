# Suivi des fonctionnalités — Moov Connect AI

**Dernière mise à jour :** Phase 1, 30 décembre 2026  
**Règle :** une fonctionnalité n'est « terminée » qu'après test. Une simulation n'est jamais présentée comme une intégration opérateur.

Légende : `terminée` · `en cours` · `non commencée` · `cadrée`

## Phase 0 — Cadrage et initialisation

| Élément | État | Preuve |
| --- | --- | --- |
| Dépôt Git | terminée | Dépôt `ebessonm-collab/YM-FTTH`, base `main` |
| Dossier de lancement versionné | terminée | [00-dossier-de-lancement.md](00-dossier-de-lancement.md) |
| Prompt de lancement versionné | terminée | [00b-prompt-de-lancement.md](00b-prompt-de-lancement.md) |
| Arborescence du monorepo | terminée | README racine et README de dossiers |
| Environnements documentés | terminée | [02-environnements.md](02-environnements.md) |
| Architecture rédigée | terminée | [01-architecture.md](01-architecture.md) |
| Analyse critique et vision reformulée | terminée | [07-analyse-critique.md](07-analyse-critique.md) |
| Modules et dépendances | terminée | [08-modules-et-dependances.md](08-modules-et-dependances.md) |
| Modèle conceptuel | terminée | [09-modele-conceptuel.md](09-modele-conceptuel.md) |
| Plan et critères de chaque phase | terminée | [10-plan-et-criteres-acceptation.md](10-plan-et-criteres-acceptation.md) |
| Conventions | terminée | [03-conventions.md](03-conventions.md) |
| Premiers contrats API | cadrée | [04-contrats-api.md](04-contrats-api.md) |
| Ambiguïtés et risques | terminée | [05-ambiguites-et-risques.md](05-ambiguites-et-risques.md) |
| Compte rendu Phase 0 | terminée | [comptes-rendus/phase-0.md](comptes-rendus/phase-0.md) |

## Phase 1 — Socle technique

| Élément | État | Preuve |
| --- | --- | --- |
| Installer Laravel 13 | terminée | `backend/`, Laravel Framework 13.50.0, PHP 8.5.14 |
| Installer Flutter | terminée | `mobile/`, Flutter 3.50.4, `flutter analyze` et `flutter test` verts |
| Initialiser Vue.js | terminée | `web-dashboard/`, `npm run build` et test Vitest verts |
| Configurer PostgreSQL et PostGIS avec l'API | terminée | Docker Compose healthy, `PostGIS_Version()` = 3.7, health API `database=ok`, `postgis=ok` |
| Migrations initiales | terminée | tables techniques Laravel, Sanctum, extension PostGIS |
| Environnements des composants | terminée | `.env.example` alignés |
| Sanctum installé | terminée | `laravel/sanctum` v4.5.0, `meta` refuse un appel anonyme |
| `GET /api/v1/health` | terminée | tests Feature + appel HTTP réel |
| `GET /api/v1/meta` protégé | terminée | 401 sans jeton, 200 avec jeton Sanctum de test |
| Les composants communiquent | terminée | dashboard et mobile appellent health ; health joint la base |
| Compte rendu Phase 1 | terminée | [comptes-rendus/phase-1.md](comptes-rendus/phase-1.md) |

Non testé sur cette machine d'agent : exécution réelle dans un émulateur Android ou sur un téléphone. L'écran Flutter a été testé par widget test avec un client HTTP simulé de test, distinct d'une mesure réseau.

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
| Schéma métier complet | non commencée |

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
| Limitation du nombre de requêtes | en cours | health limité ; le reste viendra avec l'auth et les tests |
| Sauvegardes de base | non commencée |
