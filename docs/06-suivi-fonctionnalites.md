# Suivi des fonctionnalités — Moov Connect AI

**Dernière mise à jour :** Phase C en conception, 31 décembre 2026  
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
| Premiers contrats API | terminée | [04-contrats-api.md](04-contrats-api.md) |
| Ambiguïtés et risques | terminée | [05-ambiguites-et-risques.md](05-ambiguites-et-risques.md) |
| Compte rendu Phase 0 | terminée | [comptes-rendus/phase-0.md](comptes-rendus/phase-0.md) |

## Phase 1 — Socle technique

| Élément | État | Preuve |
| --- | --- | --- |
| Installer Laravel 13 | terminée | `backend/`, Laravel Framework 13.50.0, PHP 8.5.14 |
| Installer Flutter | terminée | `mobile/`, Flutter 3.50.4, `flutter analyze` et `flutter test` verts |
| Initialiser Vue.js | terminée | `web-dashboard/`, `npm run build` et test Vitest verts |
| Configurer PostgreSQL et PostGIS avec l'API | terminée | Docker Compose healthy, `PostGIS_Version()` = 3.7 |
| Migrations initiales | terminée | tables techniques Laravel, Sanctum, extension PostGIS |
| Environnements des composants | terminée | `.env.example` alignés |
| Sanctum installé | terminée | `laravel/sanctum` v4.5.0 |
| `GET /api/v1/health` | terminée | tests Feature + appel HTTP réel |
| `GET /api/v1/meta` protégé | terminée | 401 sans authentification |
| Les composants communiquent | terminée | dashboard et mobile appellent health |
| Compte rendu Phase 1 | terminée | [comptes-rendus/phase-1.md](comptes-rendus/phase-1.md) |

## Phase 2 — Authentification et utilisateurs

| Élément | État | Preuve |
| --- | --- | --- |
| Inscription | terminée | `AuthApiTest` : compte `standard`, rôle abonné, jeton mobile |
| Connexion et déconnexion | terminée | jeton Flutter et cookie dashboard, logout révoque l'accès |
| Réinitialisation du mot de passe | terminée | reset réel de jeton Laravel, sessions précédentes révoquées |
| Vérification d'e-mail | terminée | profil refusé tant que l'adresse n'est pas vérifiée |
| Rôles et permissions | terminée | 5 rôles, accès admin refusé aux autres rôles |
| Protection des routes | terminée | 401 anonyme, 403 rôle insuffisant, garde Vue et Flutter |
| Profil, appareils, consentement | terminée | endpoints profil testés, abonnement déclaratif |
| Comptes de démonstration distincts | terminée | seed `account_kind=demo`, zones fictives |
| Schéma métier initial | terminée | migrations Phase 2, y compris tables des phases suivantes sans API métier |
| Isolation abonnés et zones | terminée | signalements, pièces jointes, incidents publiés par zone |
| Dashboard cookies Sanctum | terminée | Vitest, build, parcours navigateur CSRF + cookies, pas de jeton en localStorage |
| Flutter jetons Bearer | terminée | `flutter analyze` et tests avec client HTTP simulé |
| Compte rendu Phase 2 | terminée | [comptes-rendus/phase-2.md](comptes-rendus/phase-2.md) |

Non testé sur cette machine d'agent : exécution réelle dans un émulateur Android ou sur un téléphone. Le flux d'auth Flutter a été testé avec un client HTTP simulé.

## Phase 3 — Mesures réseau

| Élément | État | Preuve |
| --- | --- | --- |
| Serveur de mesure Go | terminée | `go test ./...`, conteneur Docker healthy, `GET /health` réel |
| Sessions de test | terminée | `POST /api/v1/tests`, jeton temporaire signé |
| Mesures depuis le client | terminée | e2e local Laravel → jeton → Go → résultats ; téléphone/émulateur à faire par Martial |
| Enregistrement des résultats | terminée | `POST /api/v1/tests/{id}/results`, `is_simulated=false` |
| Historique abonné | terminée | `GET /api/v1/tests`, isolation testée |
| Perte de paquets honnête | terminée | indicateur `non disponible`, valeur inventée refusée, aucune déduction HTTP/TCP |
| Compte rendu Phase 3 | terminée | [comptes-rendus/phase-3.md](comptes-rendus/phase-3.md) |
| Variation du temps de réponse HTTP | terminée | renommage API, base, Flutter, dashboard et docs ; migration sans perte |
| Collecte Wi-Fi facultative | terminée | RSSI, liaison, fréquence/bande, état ; SSID/BSSID jamais collectés |
| Adresses dev et HTTPS production | terminée | README, docs/02, `10.0.2.2` / IP locale |

Non testé sur cette machine d'agent : exécution réelle dans un émulateur Android ou sur un téléphone.

## Phase 4 — Diagnostic intelligent

| Élément | État | Preuve |
| --- | --- | --- |
| Conception du moteur | terminée | [11-conception-moteur-diagnostic.md](11-conception-moteur-diagnostic.md), relecture finale de Martial intégrée |
| Règles explicables | terminée | module Laravel `Diagnosis`, R1 à R10, tests unitaires S1–S15 |
| Hypothèses et confiance | terminée | formule docs/11, plancher `0.35`, frontières F34/F35/F36 |
| Recommandations | terminée | persistées dans `recommendations`, affichées mobile et dashboard |
| Seuils configurables | terminée | validation numérique, bornes et cohérence testées |
| API diagnostic | terminée | isolation abonné et interzones, rôle global `diagnosis.read.all` |
| État serveur explicite Go | terminée | `measurement_server_status` produit par Go, `unknown` si absent |
| Historique R7 précisé | terminée | malus seulement si 3 diagnostics concluants, même appareil, même serveur, < 24 h |
| Compte rendu de préparation | terminée | [comptes-rendus/phase-4-preparation.md](comptes-rendus/phase-4-preparation.md) |
| Compte rendu Phase 4 | terminée | [comptes-rendus/phase-4.md](comptes-rendus/phase-4.md) |

## Phase 5 — Signalements

| Élément | État |
| --- | --- |
| Conception des signalements | terminée | [12-conception-signalements.md](12-conception-signalements.md), 14 décisions et 4 précisions validées par Martial |
| Création | terminée | `POST /reports`, anti-doublon PostgreSQL, zone `non_affecte` |
| Qualification | terminée | support, superviseur, admin ; analyste en lecture |
| Suivi et statuts | terminée | machine à 7 statuts, réouverture unique sous 7 jours |
| Historique | terminée | `report_events` append-only, trigger PostgreSQL |
| Notifications in-app | terminée | table `notifications`, sans push ni e-mail |
| Lecture isolée des signalements | terminée | 404 autre abonné, autre zone, non affecté hors rôle global |
| Feedback diagnostic | terminée | un retour par diagnostic, `409` ensuite, aucun réentraînement |
| Liste opérateur des tests | terminée | zone, pagination, ni nom ni e-mail |
| Compte rendu de préparation | terminée | [comptes-rendus/phase-5-preparation.md](comptes-rendus/phase-5-preparation.md) |
| Pièces jointes API | terminée | 5 Mo, 3 fichiers, MIME réel, magic bytes, limite concurrente, nettoyage disque |
| Sélecteur de pièces jointes Flutter | en conception | Phase C ; non disponible tant qu'il n'est pas implémenté et testé |
| Compte rendu Phase 5 | terminée | [comptes-rendus/phase-5.md](comptes-rendus/phase-5.md) |

Les routes de lecture isolée et les politiques existent déjà. La création et le cycle de vie restent en Phase 5.

## Phase 6 — Corrélation collective

| Élément | État |
| --- | --- |
| Fondations PR A | terminée | modèles, paramètres, épisodes, index, permissions |
| Moteur de corrélation PR B | terminée | zone figée à la création ; `wifi` et `autre` exclus du calcul |
| Job et épisodes PR C | terminée | persistance consécutive ; planificateur désactivé par défaut |
| Dashboard alertes PR D | terminée | libellés français, indicateurs distincts, simulation par alerte ; pas de carte |
| Séparation simulé / réel Phase A | en relecture | moteur `6.1.0` ; périmètres réel et simulé distincts ; `source_changed` seulement si la nature de l'épisode n'a plus de donnée admissible |
| Regroupement par zone et période | terminée | fenêtre UTC inclusive, `finished_at` et soumission |
| Comptage d'abonnés distincts | terminée | `sample_size`, `distinct_subscribers`, ratio |
| Contrôle des serveurs de mesure | terminée | `unknown`, `unavailable` et `degraded` exclus |
| Génération d'alertes | terminée | épisodes candidats uniquement ; incidents hors périmètre |
| Qualification humaine des alertes | terminée | support/superviseur de zone ; analyste lecture seule |

## Phase 7 — Dashboard opérateur

| Élément | État |
| --- | --- |
| Indicateurs | non commencée |
| Cartographie | non commencée |
| Alertes | non commencée |
| Incidents | terminée | API Phase B ; écran reporté en Phase D ; [16-conception-incidents-phase-b.md](16-conception-incidents-phase-b.md) |
| Analyses | non commencée |
| Consultation des signalements par le support | non commencée |
| Connexion opérateur | terminée | cookie Sanctum, Phase 2 |

## Phase 8 — IA avancée

| Élément | État |
| --- | --- |
| Analyse statistique | non commencée |
| Détection d'anomalies | non commencée |
| Prédictions expérimentales | non commencée |
| Assistant conversationnel | non commencée |
| Évaluation des performances | non commencée |
| Sélecteur de pièces jointes Flutter | en conception | repris en Phase C ; non disponible tant qu'il n'est pas implémenté et testé |

## Phase 9 — Intégration et validation

| Élément | État |
| --- | --- |
| Tests fonctionnels | non commencée |
| Tests de sécurité | en cours | auth, rôles, isolation et CSRF local vérifiés en Phase 2 |
| Tests d'intégration | non commencée |
| Scénario de démonstration de bout en bout | non commencée |
| Documentation finale | non commencée |
| Rapport des limites | non commencée |

## Fonctionnalités transverses

| Élément | État | Preuve |
| --- | --- | --- |
| Jeux de données synthétiques identifiés | en cours | comptes et zones de démo seedés, marqués simulés |
| Journal d'audit | terminée | table `audit_logs`, `GET /admin/audit-logs` |
| Limitation du nombre de requêtes | terminée | health et routes publiques d'authentification |
| Sauvegardes de base | non commencée |
