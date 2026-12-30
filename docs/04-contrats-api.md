# Contrats API initiaux — Moov Connect AI

**Phase :** 1 — Socle technique  
**Préfixe :** `/api/v1`  
**Statut :** `GET /api/v1/health` et `GET /api/v1/meta` sont implémentés. Les autres routes restent un contrat.

Ce document ajuste la liste du document 8 du [dossier de lancement](00-dossier-de-lancement.md) pour la rendre cohérente avec le modèle de données, les rôles et le flux de mesure. Les ajouts sont marqués. Les endpoints non listés ici pourront être ajoutés plus tard, après mise à jour de ce fichier.

## 1. Règles communes

### 1.1. Authentification

- Décision validée : Laravel Sanctum. Jetons Bearer pour Flutter. Cookies SPA ou jetons pour Vue.js, à brancher en Phase 2.
- En-tête : `Authorization: Bearer <token>`
- En-tête de corrélation : `X-Request-Id` renvoyé dans chaque réponse.

### 1.2. Succès

```json
{
  "data": {},
  "meta": {
    "request_id": "9f3c2a1e-6b70-4d2a-9c11-0b7e4d8a21f0",
    "demo_mode": true
  }
}
```

Les listes ajoutent une pagination :

```json
{
  "data": [],
  "meta": {
    "request_id": "9f3c2a1e-6b70-4d2a-9c11-0b7e4d8a21f0",
    "demo_mode": true,
    "page": 1,
    "per_page": 20,
    "total": 0
  }
}
```

### 1.3. Erreur

Voir [03-conventions.md](03-conventions.md). Codes stables prévus : `unauthenticated`, `forbidden`, `not_found`, `validation_failed`, `conflict`, `rate_limited`, `measurement_session_expired`, `measurement_server_unavailable`, `internal_error`.

### 1.4. Simulation

Quand une ressource, une mesure ou un indicateur provient d'un jeu de démonstration ou d'un générateur, la réponse inclut :

```json
{
  "is_simulated": true,
  "simulation_label": "donnee_synthetique_demonstration"
}
```

Un test réellement exécuté entre le téléphone et le serveur de mesure du prototype a `is_simulated: false` pour la mesure elle-même. Le diagnostic reste une hypothèse, jamais une confirmation de panne opérateur.

### 1.5. Autorisation

| Préfixe | Rôles |
| --- | --- |
| `/auth/*` public sauf `/auth/me` et `/auth/logout` | Public ou authentifié |
| `/profile`, `/tests`, `/reports`, `/assistant` | Abonné, sur ses propres ressources |
| `/operator/*` | Agent support, analyste, superviseur, administrateur, selon l'action |
| `/admin/*` | Administrateur |

Un abonné ne lit que ses tests, ses signalements et les incidents collectifs publiables de sa zone.

## 2. Authentification

| Méthode | Chemin | Phase | Notes |
| --- | --- | --- | --- |
| POST | `/auth/register` | 2 | Crée un compte `standard`. Les comptes `demo` sont créés par seed, pas par cet endpoint public. |
| POST | `/auth/login` | 2 | |
| POST | `/auth/logout` | 2 | Révoque le jeton courant |
| GET | `/auth/me` | 2 | |
| POST | `/auth/forgot-password` | 2 | En local, le message peut être journalisé |
| POST | `/auth/reset-password` | 2 | |

`POST /auth/register` — corps minimal :

```json
{
  "name": "Awa Demo",
  "email": "awa.demo@example.test",
  "password": "********",
  "password_confirmation": "********",
  "consent_terms": true
}
```

## 3. Profil

| Méthode | Chemin | Phase | Notes |
| --- | --- | --- | --- |
| GET | `/profile` | 2 | |
| PUT | `/profile` | 2 | Zone choisie, consentements, informations d'abonnement déclaratives |
| GET | `/profile/devices` | 2 | |
| POST | `/profile/devices` | 2 | Ajout proposé, absent du document 8 |
| PUT | `/profile/consents` | 2 | Ajout proposé pour le module consentement |

Les informations d'abonnement saisies par l'abonné sont déclaratives. Elles ne sont pas une vérification auprès de Moov Africa.

## 4. Sessions de mesure et résultats

| Méthode | Chemin | Phase | Notes |
| --- | --- | --- | --- |
| POST | `/tests` | 3 | Crée `test_sessions`, choisit un `test_servers` actif |
| GET | `/tests` | 3 | Historique de l'abonné, filtre par date |
| GET | `/tests/{id}` | 3 | Session, mesures, statut |
| POST | `/tests/{id}/results` | 3 | Résultats après le trafic direct vers le serveur de mesure |
| GET | `/tests/{id}/diagnosis` | 4 | Diagnostic explicable |
| POST | `/tests/{id}/feedback` | 4 | Ajout proposé, table `diagnosis_feedback` |

### 4.1. `POST /tests`

Réponse attendue :

```json
{
  "data": {
    "id": "3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210",
    "status": "created",
    "server": {
      "id": "b2e0c1a4-1111-4222-8333-444455556666",
      "name": "Serveur de mesure prototype local",
      "base_url": "http://127.0.0.1:8080",
      "is_simulated": false
    },
    "measurement_token": "jeton-a-duree-limitee",
    "expires_at": "2026-12-30T14:40:00Z",
    "instructions": {
      "download_path": "/measure/download",
      "upload_path": "/measure/upload",
      "ping_path": "/measure/ping"
    }
  },
  "meta": {
    "request_id": "9f3c2a1e-6b70-4d2a-9c11-0b7e4d8a21f0",
    "demo_mode": true
  }
}
```

Le téléphone appelle ensuite `base_url` directement. Laravel ne relaie pas le téléchargement ni l'envoi de charge utile.

### 4.2. `POST /tests/{id}/results`

```json
{
  "started_at": "2026-12-30T14:31:02Z",
  "finished_at": "2026-12-30T14:31:28Z",
  "server_id": "b2e0c1a4-1111-4222-8333-444455556666",
  "measurement_token": "jeton-a-duree-limitee",
  "network": {
    "download_mbps": 42.5,
    "upload_mbps": 11.2,
    "rtt_ms": 28.4,
    "jitter_ms": 3.1,
    "packet_loss_pct": 0.4,
    "server_response_quality": "ok"
  },
  "wifi": {
    "available": true,
    "rssi_dbm": -67,
    "band_ghz": 5,
    "ssid_collected": false
  },
  "conditions": {
    "connection_type": "wifi",
    "app_version": "0.1.0"
  },
  "zone_id": "7a1e2c90-aaaa-4bbb-8ccc-ddddeeeeffff"
}
```

Règles :

- le jeton doit correspondre à la session et ne pas être expiré ;
- les valeurs numériques sont bornées et validées ;
- un second envoi identique est rejeté ou ignoré de façon idempotente, pour éviter les doublons ;
- le SSID n'est pas collecté par défaut ;
- `zone_id` désigne une zone autorisée, pas une adresse.

Les valeurs ci-dessus sont un exemple de contrat. Ce ne sont pas des mesures Moov Africa.

## 5. Diagnostic

`GET /tests/{id}/diagnosis` renvoie au minimum :

- `conclusion_code` parmi : `connexion_satisfaisante`, `degradation_probable_wifi`, `degradation_probable_connexion`, `latence_anormale`, `perte_de_paquets`, `resultat_insuffisant`, `test_invalide_ou_serveur_indisponible` ;
- `hypotheses[]` avec `code`, `label`, `confidence`, `evidence[]` ;
- `observed_values` ;
- `recommendations[]` ;
- `engine_version` ;
- `confidence` ;
- `disclaimer` rappelant qu'il s'agit d'une mesure de bout en bout depuis le téléphone.

Plusieurs hypothèses peuvent coexister.

## 6. Signalements

| Méthode | Chemin | Phase | Notes |
| --- | --- | --- | --- |
| POST | `/reports` | 5 | |
| GET | `/reports` | 5 | Abonné : les siens. Support : selon permission |
| GET | `/reports/{id}` | 5 | |
| POST | `/reports/{id}/comments` | 5 | Commentaire visible selon le rôle |
| POST | `/reports/{id}/attachments` | 5 | Ajout proposé |
| PATCH | `/operator/reports/{id}` | 5 | Ajout proposé : qualification et statut |

Statuts : `nouveau`, `en_attente_de_qualification`, `en_cours_analyse`, `en_investigation`, `resolu`, `rejete`, `cloture`.

Un commentaire interne n'est jamais renvoyé à l'abonné.

## 7. Assistant

| Méthode | Chemin | Phase |
| --- | --- | --- |
| POST | `/assistant/messages` | 8 |
| GET | `/assistant/conversations` | 8 |
| GET | `/assistant/conversations/{id}` | 8 |

En mode démonstration, l'assistant peut s'appuyer sur des règles et des mesures déjà enregistrées. Toute réponse générée indique ses limites. Une hypothèse n'est pas une panne confirmée.

## 8. Dashboard opérateur

| Méthode | Chemin | Phase | Notes |
| --- | --- | --- | --- |
| GET | `/operator/overview` | 7 | Chaque indicateur porte `period` et `scope` |
| GET | `/operator/alerts` | 6-7 | |
| GET | `/operator/alerts/{id}` | 6-7 | Inclut `alert_evidence` |
| POST | `/operator/alerts/{id}/confirm` | 6-7 | |
| POST | `/operator/alerts/{id}/reject` | 6-7 | |
| POST | `/operator/alerts/{id}/assign` | 7 | Ajout proposé |
| POST | `/operator/alerts/{id}/comments` | 7 | Ajout proposé |
| POST | `/operator/alerts/{id}/to-incident` | 7 | Ajout proposé, distinct de la confirmation |
| GET | `/operator/incidents` | 7 | |
| POST | `/operator/incidents` | 7 | Création depuis une alerte |
| GET | `/operator/incidents/{id}` | 7 | Ajout proposé |
| PUT | `/operator/incidents/{id}` | 7 | |
| POST | `/operator/incidents/{id}/events` | 7 | Ajout proposé, historique |
| GET | `/operator/analytics` | 7 | |
| GET | `/operator/map` | 7 | Agrégats de zone, pas de coordonnées personnelles par défaut |
| GET | `/operator/reports` | 5-7 | Ajout proposé pour l'agent support |
| GET | `/operator/predictions` | 8 | Ajout proposé, séparé des alertes confirmées |

Les prédictions ne sont pas mélangées aux alertes et incidents confirmés.

## 9. Administration

| Méthode | Chemin | Phase |
| --- | --- | --- |
| GET | `/admin/users` | 2 |
| POST | `/admin/users` | 2 |
| PUT | `/admin/users/{id}` | 2 |
| GET | `/admin/zones` | 2-6 |
| POST | `/admin/zones` | 2-6 |
| GET | `/admin/audit-logs` | 2 |
| GET | `/admin/test-servers` | 3 |
| POST | `/admin/test-servers` | 3 |
| PUT | `/admin/diagnosis-settings` | 4 |
| GET | `/admin/roles` | 2 |

Les endpoints serveurs, paramètres et rôles sont des ajouts proposés, nécessaires au rôle administrateur du document 2.

## 10. Notifications abonné

Ajout proposé, absent du document 8, requis par le module 7 mobile :

| Méthode | Chemin | Phase |
| --- | --- | --- |
| GET | `/notifications` | 5 |
| POST | `/notifications/{id}/read` | 5 |
| GET | `/zones/{id}/published-incidents` | 7 |

## 11. Serveur de mesure

Ce serveur n'est pas préfixé par `/api/v1` Laravel. Contrat initial, à figer en Phase 3 :

| Méthode | Chemin | Rôle |
| --- | --- | --- |
| GET | `/health` | Disponibilité |
| GET | `/measure/download` | Flux descendant, jeton de session |
| POST | `/measure/upload` | Flux montant, jeton de session |
| GET | `/measure/ping` | Échantillons RTT |

Le serveur refuse un jeton absent, expiré ou déjà consommé au-delà de la politique définie. Il ne stocke pas le diagnostic.

## 12. Moteur Python

Contrat interne, non exposé au mobile ni au dashboard :

| Méthode | Chemin | Rôle |
| --- | --- | --- |
| GET | `/health` | Disponibilité |
| POST | `/internal/correlation/run` | Corrélation sur une fenêtre |
| POST | `/internal/analytics/run` | Agrégats et tendances |
| POST | `/internal/predictions/run` | Prédiction expérimentale, Phase 8 |

Laravel reste le seul point d'entrée des interfaces.

## 13. Mode démonstration

En `DEMO_MODE=true` :

- les comptes seedés sont `account_kind=demo` ;
- les zones sont fictives ;
- les abonnés supplémentaires du scénario collectif peuvent être simulés, et chaque mesure simulée porte `is_simulated=true` ;
- le dashboard affiche le périmètre, la période et le caractère simulé des séries concernées ;
- aucun libellé ne présente le prototype comme branché aux systèmes de Moov Africa.

Le test lancé par l'abonné de démonstration depuis son téléphone vers le serveur de mesure du prototype reste un test réel du prototype. Il n'est pas une mesure officielle de l'opérateur.

## 14. Santé du socle, Phase 1

Le prompt de lancement exige qu'aucun endpoint ne soit non protégé. La seule exception documentée est la santé publique, parce que le dashboard, le mobile, un script de supervision ou Docker doivent pouvoir savoir si l'API répond avant toute authentification. Cette exception est volontairement étroite.

| Méthode | Chemin | Auth | Protection |
| --- | --- | --- | --- |
| GET | `/api/v1/health` | Non | Endpoint minimal, aucune donnée sensible, limitation de débit |
| GET | `/api/v1/meta` | Sanctum | Refus `401` sans jeton |

Pourquoi `health` reste public :

- il ne renvoie ni secret, ni configuration interne, ni donnée personnelle ;
- il sert uniquement à prouver que les composants communiquent ;
- il est limité à `HEALTH_RATE_LIMIT_PER_MINUTE` requêtes par minute et par adresse, 30 par défaut ;
- tout autre endpoint, y compris `meta`, exige Sanctum.

Réponse réelle observée en Phase 1 :

```json
{
  "data": {
    "status": "ok",
    "service": "moov-connect-ai-api",
    "version": "0.1.0",
    "database": "ok",
    "postgis": "ok"
  },
  "meta": {
    "request_id": "9f3c2a1e-6b70-4d2a-9c11-0b7e4d8a21f0",
    "demo_mode": true
  }
}
```

Si la base ou PostGIS ne répond pas, le statut HTTP est `503` et `data.status` vaut `degraded`.

`GET /api/v1/meta`, une fois authentifié, renvoie la version d'API, la phase, le mode démonstration et un rappel qu'il n'y a aucune intégration Moov Africa.
