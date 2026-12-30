# Plan d'exécution priorisé et critères d'acceptation

**Référence :** [dossier de lancement](00-dossier-de-lancement.md), document 10, et [prompt de lancement](00b-prompt-de-lancement.md)  
**Règle :** une phase n'est déclarée terminée que si ses critères sont satisfaits et testés.

Le prompt de lancement et le dossier utilisent les mêmes numéros de phase, avec un libellé parfois plus court dans le prompt. Le découpage retenu est celui du dossier, précisé ci-dessous.

## Plan priorisé

1. Phase 0 — comprendre, architecturer, documenter, attendre la validation.
2. Phase 1 — faire communiquer les composants, sans métier.
3. Phase 2 — protéger les données : schéma utile et authentification.
4. Phase 3 — mesurer réellement, sans faux résultat.
5. Phase 4 — diagnostiquer avec des hypothèses, pas des certitudes.
6. Phase 5 — signaler et suivre.
7. Phase 6 — corréler sans confirmer tout seul.
8. Phase 7 — donner aux équipes une vue exploitable.
9. Phase 8 — ajouter l'analyse avancée et l'assistant, avec leurs limites.
10. Phase 9 — intégrer, tester, démontrer.

## Phase 0 — Cadrage et architecture

**Objectif :** analyser le dossier, poser l'architecture, les contrats, les risques et les décisions.

**Critères d'acceptation :**

- le dossier source est versionné ;
- l'architecture, les composants et le flux de diagnostic sont documentés ;
- les modules, le modèle conceptuel, le plan et les risques existent ;
- les décisions bloquantes sont listées ;
- aucune application métier n'est présentée comme déjà construite.

## Phase 1 — Socle technique

**Objectif :** initialiser les composants pour qu'ils communiquent.

**Critères d'acceptation :**

- Laravel 13 tourne avec PHP 8.5 dans `backend/` ;
- PostgreSQL + PostGIS répond, l'extension est activée par migration ;
- Sanctum est installé ;
- `GET /api/v1/health` est le seul endpoint API public, minimal, limité en débit, et rend l'état application + base + PostGIS + version ;
- tout autre endpoint API, dont `GET /api/v1/meta`, refuse un appel non authentifié ;
- les erreurs API suivent le format JSON convenu ;
- le dashboard Vue.js appelle la santé et affiche « données de démonstration / simulation » ;
- l'application Flutter Android appelle la santé avec une URL configurable ;
- `php artisan test`, `npm run build` et, si le SDK est disponible, `flutter analyze` et `flutter test` sont verts ;
- Docker Compose PostGIS démarre ;
- aucun secret n'est versionné ;
- aucune donnée Moov Africa n'est inventée.

## Phase 2 — Base de données et authentification

**Objectif :** persister le modèle utile et permettre inscription, connexion, rôles et profil.

**Critères d'acceptation :**

- migrations métier initiales en place ;
- inscription, connexion, déconnexion et `GET /auth/me` fonctionnent ;
- les routes métier refusent un appel non authentifié ;
- les rôles limitent l'accès ;
- les comptes `demo` sont distincts des comptes `standard` ;
- mobile et dashboard peuvent s'authentifier ;
- les tests d'authentification passent.

## Phase 3 — Serveur de mesure et collecte

**Objectif :** permettre un test réel depuis le téléphone, sans faire transiter la charge par Laravel.

**Critères d'acceptation :**

- le serveur de mesure reçoit un test réel ;
- Laravel crée la session et reçoit les résultats ;
- aucun résultat n'est inventé ni présenté comme mesure officielle Moov ;
- l'historique de l'abonné affiche ses tests ;
- un test réel vers le serveur du prototype a été exécuté, ou l'impossibilité est documentée.

## Phase 4 — Moteur de diagnostic

**Objectif :** produire un diagnostic explicable.

**Critères d'acceptation :**

- les règles sont versionnées et configurables ;
- chaque diagnostic porte hypothèses, preuves, confiance et version du moteur ;
- aucune certitude injustifiée n'est affichée ;
- les tests unitaires des règles passent.

## Phase 5 — Signalements et suivi

**Objectif :** créer, qualifier et suivre un signalement.

**Critères d'acceptation :**

- l'abonné crée et suit son signalement ;
- le support qualifie selon son rôle ;
- les statuts du dossier sont respectés ;
- les notifications in-app existent ;
- un commentaire interne n'est pas renvoyé à l'abonné.

## Phase 6 — Corrélation collective

**Objectif :** détecter une anomalie commune, sans confirmer un incident.

**Critères d'acceptation :**

- le regroupement compte des abonnés distincts ;
- les seuils sont configurables ;
- une alerte porte des justificatifs ;
- aucune alerte n'est transformée en incident sans validation humaine.

## Phase 7 — Dashboard opérateur

**Objectif :** rendre la plateforme utilisable par les équipes.

**Critères d'acceptation :**

- indicateurs avec périmètre et période ;
- carte agrégée, sans coordonnées personnelles par défaut ;
- l'analyste reste strictement en lecture seule sur les alertes : il ne peut ni confirmer, ni rejeter, ni transformer une alerte en incident ;
- un incident peut être créé et suivi ;
- les données simulées sont identifiées.

## Phase 8 — Analytique avancée et assistant

**Objectif :** ajouter statistiques, anomalies, prédiction expérimentale et assistant.

**Critères d'acceptation :**

- les prédictions sont séparées des alertes confirmées ;
- leurs limites sont affichées ;
- l'assistant ne présente jamais une hypothèse comme une panne confirmée ;
- les jeux d'évaluation sont documentés.

## Phase 9 — Intégration, tests et démonstration

**Objectif :** livrer une version candidate à la soutenance.

**Critères d'acceptation :**

- le scénario du document 13 fonctionne de bout en bout ;
- les tests fonctionnels, d'intégration et de sécurité prévus ont été exécutés ;
- la documentation d'installation et le guide de démonstration sont à jour ;
- les limites restantes sont écrites ;
- aucune étape présentée comme automatique ne cache une intervention manuelle.
