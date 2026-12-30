# Architecture cible — Moov Connect AI

**Phase :** préparation Phase 4 — collecte Wi-Fi et indicateurs honnêtes  
**Statut :** architecture cible, serveur de mesure Go séparé, authentification Flutter par jeton et dashboard par cookies Sanctum  
**Référence :** [dossier de lancement](00-dossier-de-lancement.md), documents 3, 4, 8, 9 et 11

Ce document décrit l'architecture visée. En Phase 1, les squelettes Laravel, Flutter et Vue.js existent et communiquent via `GET /api/v1/health`. Le serveur de mesure sera créé en Phase 3. Le moteur Python sera créé lorsque l'analyse le nécessitera.

## 1. Principes

1. Monolithe modulaire Laravel pour l'API, l'authentification, les diagnostics, les signalements, les alertes et les incidents.
2. Un service n'est séparé que si la séparation apporte un bénéfice réel. Le serveur de mesure et le moteur Python sont séparés pour cette raison.
3. Le trafic de mesure (débit, latence, perte de paquets) transite entre le téléphone et le serveur de mesure. Laravel crée la session, puis reçoit les résultats.
4. Les échanges entre composants sont documentés dans [04-contrats-api.md](04-contrats-api.md).
5. Les données de démonstration sont identifiées comme simulées. Aucune donnée réelle de Moov Africa n'est inventée.
6. Un test réalisé depuis un téléphone n'est jamais présenté comme une mesure officielle de l'opérateur.
7. Signalement, alerte et incident restent trois objets distincts.

## 2. Composants

| Composant | Dossier | Technologie prévue | Rôle |
| --- | --- | --- | --- |
| Application mobile abonné | `mobile/` | Flutter | Interface, authentification, lancement des tests, collecte autorisée, diagnostics, signalements, notifications |
| API | `backend/` | Laravel 13, PHP 8.3+ (PHP 8.5 en local) | Auth, utilisateurs, sessions de test, résultats, orchestration du diagnostic, signalements, alertes, incidents, journaux |
| Base de données | `infra/` | PostgreSQL + PostGIS | Stockage relationnel, historiques, zones, requêtes spatiales, agrégations |
| Dashboard opérateur | `web-dashboard/` | Vue.js 3 | Vue générale, alertes, carte, incidents, analyses |
| Moteur analytique | `analytics/` | Python, FastAPI lorsque nécessaire | Statistiques, anomalies, corrélation, prédiction expérimentale, évaluation |
| Serveur de mesure | `measurement/` | Go, Docker Compose, port 8085 | Réception directe des tests de connectivité |
| Documentation | `docs/` | Markdown | Cadrage, contrats, suivi |
| Jeux de démonstration | `data/` | Fichiers versionnés | Données synthétiques, toujours marquées simulées |

Le serveur de mesure est un composant de l'architecture (document 3) même s'il n'apparaît pas dans la liste courte de la mission Phase 0. Il est donc présent dans l'arborescence. Voir [05-ambiguites-et-risques.md](05-ambiguites-et-risques.md).

## 3. Vue d'ensemble

```mermaid
flowchart LR
  subgraph clients [Interfaces]
    Mobile["Application Flutter"]
    Dash["Dashboard Vue.js"]
  end

  subgraph plateforme [Plateforme]
    API["API Laravel"]
    DB[("PostgreSQL + PostGIS")]
    Mesure["Serveur de mesure"]
    Py["Moteur Python"]
  end

  Mobile -->|"HTTPS API métier"| API
  Dash -->|"HTTPS API opérateur"| API
  API --> DB
  Mobile -->|"Trafic de mesure uniquement"| Mesure
  Mobile -->|"Résultats de mesure"| API
  API -->|"Jobs d'analyse"| Py
  Py -->|"Résultats analytiques"| DB
```

Le dashboard et l'application mobile n'accèdent pas directement à PostgreSQL, au moteur Python, ni aux tables internes.

## 4. Flux de données

### 4.1. Flux métier

```mermaid
sequenceDiagram
  participant A as Abonné Flutter
  participant L as API Laravel
  participant D as PostgreSQL
  participant O as Dashboard Vue.js

  A->>L: Authentification et actions métier
  L->>D: Lecture et écriture
  D-->>L: Données autorisées
  L-->>A: Réponse API
  O->>L: Consultation et actions opérateur
  L->>D: Lecture et écriture selon le rôle
  L-->>O: Indicateurs, alertes, incidents
```

### 4.2. Flux de mesure

Le trafic de mesure ne transite pas par Laravel.

```mermaid
sequenceDiagram
  participant A as Abonné Flutter
  participant L as API Laravel
  participant M as Serveur de mesure
  participant D as PostgreSQL

  A->>L: POST /api/v1/tests
  L->>D: Créer test_sessions
  L-->>A: Session, serveur, jeton de mesure à durée limitée
  A->>M: Tests de débit, temps de réponse HTTP, variation HTTP
  M-->>A: Mesures brutes du serveur
  A->>L: POST /api/v1/tests/{id}/results
  L->>D: Enregistrer network_measurements et wifi_measurements
  L->>L: Orchestrer le diagnostic
  L-->>A: Diagnostic, hypothèses, recommandations
```

Laravel vérifie que les résultats correspondent à une session ouverte, à l'abonné authentifié, au serveur annoncé et à une fenêtre de temps valide. Le serveur de mesure ne décide pas du diagnostic.

### 4.3. Flux analytique

```mermaid
sequenceDiagram
  participant L as API Laravel
  participant Q as File de travaux
  participant P as Moteur Python
  participant D as PostgreSQL

  L->>Q: Demander une analyse
  Q->>P: Lancer le traitement
  P->>D: Lire mesures, zones, historiques autorisés
  P->>D: Écrire alertes, tendances, versions de modèles
  P-->>L: Statut du traitement
```

En Phase 1, ce flux n'est pas encore implémenté. Le moteur de règles de diagnostic de la Phase 4 peut d'abord vivre dans Laravel, tant qu'il reste explicable et versionné. Le passage vers Python se fera lorsque l'analyse statistique ou la corrélation le justifiera. Cette décision est listée dans [05-ambiguites-et-risques.md](05-ambiguites-et-risques.md).

## 5. Modules Laravel prévus

Le backend reste un seul déploiement. Les modules ci-dessous organisent le code.

| Module | Responsabilité | Phase principale |
| --- | --- | --- |
| Identity | Inscription, connexion, sessions, mots de passe, consentement | 2 |
| Access | Rôles, permissions, politiques d'accès | 2 |
| Profile | Profil abonné, appareils, zone choisie ou autorisée | 2 |
| Measurement | Sessions de test, serveurs, réception des résultats | 3 |
| Diagnosis | Orchestration, règles, hypothèses, confiance, recommandations | 4 |
| Reports | Signalements, commentaires, pièces jointes, statuts | 5 |
| Correlation | Regroupement spatio-temporel, génération d'alertes | 6 |
| Incidents | Qualification, affectation, historique | 6 et 7 |
| Operator | Vue générale, carte, analyses, exports de consultation | 7 |
| Notifications | Événements destinés à l'abonné | 5 à 7 |
| Assistant | Conversations, messages, garde-fous | 8 |
| Admin | Utilisateurs, zones, paramètres, serveurs, audit | 2 et suivantes |
| Audit | Journal des actions sensibles | 2 et suivantes |

```mermaid
flowchart TB
  subgraph laravel [Monolithe Laravel]
    Identity[Identity]
    Access[Access]
    Profile[Profile]
    Measurement[Measurement]
    Diagnosis[Diagnosis]
    Reports[Reports]
    Correlation[Correlation]
    Incidents[Incidents]
    Operator[Operator]
    Notifications[Notifications]
    Assistant[Assistant]
    Admin[Admin]
    Audit[Audit]
  end

  Identity --> Access
  Profile --> Identity
  Measurement --> Diagnosis
  Diagnosis --> Reports
  Diagnosis --> Correlation
  Reports --> Incidents
  Correlation --> Incidents
  Incidents --> Notifications
  Operator --> Correlation
  Operator --> Incidents
  Admin --> Audit
```

## 6. Données

Le modèle initial reprend les tables du document 4. Les migrations Laravel, et non un dossier `database/` séparé à la racine, porteront ce modèle à partir de la Phase 1. Justification : une seule source de vérité pour le schéma, les seeders et les tests.

Distinctions à conserver dans le schéma :

- `user_reports` : déclaration d'un abonné.
- `alerts` : événement généré par le système.
- `incidents` : événement qualifié et pris en charge.

Provenance obligatoire sur les mesures et les jeux de démonstration : `source`, `is_simulated`, horodatage, serveur, version des règles.

Géographie : une mesure peut être rattachée à une zone (`geographic_zones`) choisie ou autorisée. L'adresse exacte n'est pas enregistrée par défaut. Les coordonnées précises, si elles sont un jour collectées, exigent consentement et justification.

## 7. Diagnostic, corrélation et IA

Ordre imposé par le document 7 :

1. Règles explicables.
2. Analyse statistique.
3. Apprentissage automatique expérimental.
4. Prédiction, seulement avec un historique suffisant et des limites affichées.
5. Assistant conversationnel, qui ne présente jamais une hypothèse comme une panne confirmée.

Les seuils de diagnostic et de corrélation sont configurables. Aucun seuil contractuel de Moov Africa n'est inventé. Le seuil de trois abonnés distincts est une valeur initiale de démonstration.

## 8. Sécurité et confidentialité dans l'architecture

- HTTPS dès qu'un environnement est déployé hors de la machine locale.
- Jetons d'API à durée limitée, secrets hors du dépôt.
- Autorisation par rôle sur chaque endpoint.
- Limitation du nombre de requêtes, en particulier sur l'authentification et la création de tests.
- Le dashboard n'affiche pas d'identité personnelle inutile.
- Les comptes de démonstration sont distincts des comptes réels (`account_kind = demo | standard`).
- Les journaux d'audit couvrent les actions sensibles.

## 9. Arborescence retenue

Le document 11 propose une arborescence plus imbriquée (`mobile/app_flutter`, `documentation/`, `deployment/docker`, etc.). La Phase 0 retient une structure plus plate, justifiée ci-dessous.

```
YM-FTTH/
├── backend/            API Laravel (Phase 1)
├── mobile/             Application Flutter (Phase 1)
├── web-dashboard/      Dashboard Vue.js (Phase 1)
├── analytics/          Moteur Python (squelette plus tard, usage Phase 6-8)
├── measurement/        Serveur de mesure (Phase 3, préparation Phase 1)
├── infra/              Docker Compose PostgreSQL + PostGIS
├── data/               Jeux de démonstration simulés
├── docs/               Documentation de cadrage
├── scripts/            Scripts d'aide
├── .editorconfig
├── .gitignore
└── README.md
```

Justifications :

- Un seul livrable par composant : le sous-dossier `app_flutter` ou `api_laravel` n'apporte pas de séparation utile au démarrage.
- `docs/` regroupe le cadrage Phase 0 demandé. Les sous-dossiers du document 11 pourront être ajoutés quand le volume documentaire le justifiera.
- `infra/` porte Docker Compose, à la place de `deployment/docker` et d'un `docker-compose.yml` racine, pour garder la racine lisible.
- `measurement/` est ajouté parce que le document 3 en fait un composant obligatoire, distinct de Laravel.
- Les migrations restent dans Laravel, conformément à l'écosystème du framework.

## 10. État après la Phase 3

Construit :

- Laravel 13, Sanctum, rôles, permissions, profil, consentements, schéma métier initial ;
- Flutter : connexion par jeton Bearer, test réel et historique ;
- Vue.js : connexion par cookies de session Sanctum ;
- PostgreSQL + PostGIS, zones fictives de démonstration ;
- serveur de mesure Go, Docker, port 8085, sans accès PostgreSQL.

Pas encore construit :

- diagnostic, signalements complets, corrélation, dashboard métier ;
- moteur Python.

Voir [06-suivi-fonctionnalites.md](06-suivi-fonctionnalites.md) et [10-plan-et-criteres-acceptation.md](10-plan-et-criteres-acceptation.md).
