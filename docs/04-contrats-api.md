# Contrats API — Moov Connect AI

**Phase :** Phase 5 — signalements  
**Préfixe :** `/api/v1`  
**Statut :** les routes de santé, d'authentification, de profil, d'administration Phase 2, d'isolation, de sessions de test, d'historique, de diagnostic et de signalements Phase 5 sont implémentées. Le dashboard métier Phase 7 reste un contrat.

Ce document ajuste la liste du document 8 du [dossier de lancement](00-dossier-de-lancement.md). Les ajouts sont marqués. Martial a validé la structure générale le 30 décembre 2026, avec les cinq précisions ci-dessous.

## 1. Règles communes

### 1.1. Authentification

Décision validée par Martial :

- Flutter : jetons Bearer Sanctum.
- Vue.js : cookies de session Sanctum, sans stockage dans `localStorage`.
- Laravel : gestion centralisée des authentifications et permissions.
- Serveur de mesure : jetons temporaires spécifiques aux sessions de mesure, Phase 3.

Modes :

- Mobile : `POST /auth/login` avec `client=mobile` et `device_name`. La réponse contient `token`. Les appels suivants envoient `Authorization: Bearer <token>`.
- Dashboard : `GET /sanctum/csrf-cookie`, puis `POST /auth/login` avec `client=dashboard`, cookies et en-tête `X-XSRF-TOKEN`. La réponse ne contient pas de jeton.
- En-tête de corrélation : `X-Request-Id` renvoyé dans chaque réponse.

Domaines stateful locaux : `localhost`, `127.0.0.1`, `localhost:5173`, `127.0.0.1:5173`. CORS autorise ces origines avec `credentials`. En production : HTTPS, cookies `HttpOnly` et `Secure`.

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

Voir [03-conventions.md](03-conventions.md). Codes stables : `unauthenticated`, `forbidden`, `not_found`, `validation_failed`, `conflict`, `csrf_mismatch`, `email_unverified`, `rate_limited`, `measurement_session_expired`, `measurement_server_unavailable`, `internal_error`.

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
| `/auth/*` public sauf `/auth/me`, `/auth/logout`, sessions et vérification | Public ou authentifié |
| `/profile`, `/tests`, `/reports`, `/assistant` | Abonné, sur ses propres ressources |
| `/operator/*` | Agent support, analyste, superviseur, administrateur, selon l'action |
| `/admin/*` | Administrateur |

Un abonné ne lit que ses tests, ses signalements et les incidents collectifs publiables de sa zone.

## 2. Authentification

| Méthode | Chemin | Phase | Auth | Notes |
| --- | --- | --- | --- | --- |
| POST | `/auth/register` | 2 | Public, limité | Crée un compte `standard` abonné. Les comptes `demo` sont seedés. |
| POST | `/auth/login` | 2 | Public, limité | `client=mobile` ou `client=dashboard` |
| POST | `/auth/logout` | 2 | Oui | Révoque le jeton ou la session cookie courante |
| POST | `/auth/logout-all` | 2 | Oui | Révoque tous les jetons et sessions |
| GET | `/auth/me` | 2 | Oui | |
| POST | `/auth/forgot-password` | 2 | Public, limité | En local, le message est journalisé |
| POST | `/auth/reset-password` | 2 | Public, limité | Révoque les sessions existantes |
| POST | `/auth/email/verification-notification` | 2 | Oui, limité | Renvoi du message de vérification |
| GET | `/auth/email/verify/{id}/{hash}` | 2 | Lien signé | |
| GET | `/auth/sessions` | 2 | Oui | Sessions cookie et jetons du compte |
| DELETE | `/auth/sessions/{id}` | 2 | Oui | Révocation d'une session ou d'un jeton |

`POST /auth/register` — corps minimal :

```json
{
  "name": "Awa Demo",
  "email": "awa.demo@example.test",
  "password": "********",
  "password_confirmation": "********",
  "consent_terms": true,
  "client": "mobile",
  "device_name": "flutter-android"
}
```

### 2.1. Limitation de débit et routes publiques

Les routes publiques d'authentification sont limitées :

- connexion : 5 tentatives par minute et par couple e-mail + adresse, configurable ;
- inscription : 5 par minute et par adresse ;
- mot de passe oublié, réinitialisation et vérification : 3 par minute et par adresse.

Un dépassement renvoie `429` et `rate_limited`. Les messages d'échec de connexion ne précisent pas si l'e-mail existe.

### 2.2. Vérification d'e-mail et révocation des sessions

Politique retenue en Phase 2 :

- l'inscription crée un compte non vérifié et prépare un message de vérification ;
- `GET /auth/me`, la déconnexion et le renvoi de vérification restent possibles avant vérification ;
- les routes métier, le profil et l'administration exigent une adresse vérifiée ;
- les comptes de démonstration seedés sont déjà vérifiés ;
- une réinitialisation de mot de passe, une désactivation de compte ou `logout-all` révoquent jetons et sessions cookie ;
- en production, les messages partent par le canal mail configuré. En local, `MAIL_MAILER=log`.

## 3. Profil

| Méthode | Chemin | Phase | Notes |
| --- | --- | --- | --- |
| GET | `/profile` | 2 | Profil du compte authentifié uniquement |
| PUT | `/profile` | 2 | Zone choisie, informations d'abonnement déclaratives |
| GET | `/profile/devices` | 2 | |
| POST | `/profile/devices` | 2 | Ajout proposé, absent du document 8 |
| GET | `/profile/consents` | 2 | Ajout Phase 2 |
| PUT | `/profile/consents` | 2 | Ajout proposé pour le module consentement |
| GET | `/zones` | 2 | Liste des zones autorisées, sans géométrie précise |

Les informations d'abonnement saisies par l'abonné sont déclaratives. Elles ne sont pas une vérification auprès de Moov Africa. `subscription_info_verified` reste `false`. Les champs `declared_download_mbps` et `declared_upload_mbps` sont facultatifs. Chaque sens n'est comparé que s'il est renseigné.

## 4. Sessions de mesure et résultats

| Méthode | Chemin | Phase | Notes |
| --- | --- | --- | --- |
| POST | `/tests` | 3 | Crée `test_sessions`, choisit un `test_servers` actif |
| GET | `/tests` | 3 | Historique de l'abonné, filtre par date |
| GET | `/tests/{id}` | 3 | Session, mesures, statut |
| POST | `/tests/{id}/results` | 3 | Résultats après le trafic direct vers le serveur de mesure |
| GET | `/tests/{id}/diagnosis` | 4 | Diagnostic explicable. Implémenté. |
| POST | `/tests/{id}/feedback` | 5 | Implémenté : un retour par diagnostic, non modifiable, aucun réentraînement. |
| GET | `/tests/{id}/feedback` | 5 | Implémenté. Titulaire seulement. |
| GET | `/operator/tests` | 5 | Implémenté : liste isolée par zone, sans nom ni e-mail. |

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
      "base_url": "http://127.0.0.1:8085",
      "is_simulated": false
    },
    "measurement_token": "mct1.<payload>.<signature>",
    "expires_at": "2026-12-30T14:40:00Z",
    "instructions": {
      "health_path": "/health",
      "config_path": "/config",
      "ping_path": "/ping",
      "download_path": "/download",
      "upload_path": "/upload",
      "authorization": "Bearer <measurement_token>"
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
    "http_response_time_variation_ms": 3.1,
    "http_response_time_variation_available": true,
    "packet_loss_pct": null,
    "packet_loss_available": false,
    "packet_loss_unavailable_reason": "http_tcp_cannot_establish_packet_loss",
    "server_response_quality": "ok"
  },
  "wifi": {
    "available": true,
    "collection_status": "collected",
    "connection_state": "connected",
    "connection_state_status": "available",
    "connection_state_source": "android_connectivity_manager",
    "rssi_dbm": -67,
    "rssi_status": "available",
    "rssi_source": "android_wifi_manager",
    "link_speed_mbps": 144,
    "link_speed_status": "available",
    "link_speed_source": "android_wifi_manager",
    "frequency_mhz": 5180,
    "frequency_status": "available",
    "frequency_source": "android_wifi_manager",
    "band_ghz": 5,
    "band_status": "available",
    "band_source": "android_wifi_manager",
    "ssid_collected": false,
    "bssid_collected": false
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
- un second envoi identique est rejoué de façon idempotente, pour éviter les doublons ;
- le SSID et le BSSID ne sont jamais collectés à ce stade ; leur présence dans le corps est refusée ;
- chaque champ Wi-Fi est facultatif et porte un statut (`available`, `permission_denied`, `unsupported`, `not_connected_to_wifi`, `unavailable`, `consent_not_granted`, `not_collected`, `error`) et une provenance ;
- sans consentement `measurements` de la Phase 2, les valeurs Wi-Fi ne sont pas persistées ; le test réseau reste enregistré ;
- une collecte Wi-Fi indisponible n'empêche pas l'enregistrement de la mesure ;
- `zone_id` désigne une zone autorisée, pas une adresse ;
- la zone d'une session est figée à la création ; un `zone_id` encore transmis dans `POST /tests/{id}/results` est ignoré et ne modifie ni `geographic_zone_id` ni `zone_source` ;
- `packet_loss_available` doit rester `false` et `packet_loss_pct` doit rester `null` tant qu'une méthode UDP ou ICMP fiable n'est pas implémentée ; une valeur inventée ou déduite de HTTP/TCP est refusée ;
- `http_response_time_variation_ms` est la variation du temps de réponse HTTP, indicateur complémentaire ; ce n'est pas un jitter réseau au sens strict ;
- les anciens champs `jitter_ms` et `jitter_available` restent acceptés en entrée pendant la transition, puis sont stockés et renvoyés sous le nom explicite.

Les valeurs ci-dessus sont un exemple de contrat. Ce ne sont pas des mesures Moov Africa.

## 5. Diagnostic

`GET /tests/{id}/diagnosis` est protégé par Sanctum. L'abonné ne lit que ses sessions ; un autre abonné reçoit `404`. Support, analyste et superviseur ne lisent que les diagnostics de leur zone de profil. Un opérateur de zone A qui demande une session de zone B reçoit `404`. Seul un rôle global explicitement autorisé (`diagnosis.read.all`, administrateur) voit toutes les zones. Un compte sans permission reçoit `403`. Un appel anonyme reçoit `401`.

Les résultats de mesure doivent transmettre `measurement_server_status` produit par le serveur Go, avec `measurement_server_status_source=go_measurement_server`. Une valeur absente ou ambiguë est enregistrée `unknown`. Un transfert nul ne suffit pas à déclarer le serveur `unavailable`.

Le diagnostic est déclenché après l'enregistrement des résultats. Si le moteur échoue, la mesure reste enregistrée.

`GET /tests/{id}/diagnosis` renvoie, selon [11-conception-moteur-diagnostic.md](11-conception-moteur-diagnostic.md) :

- `diagnostic_status` : `conclusive` ou `inconclusive` ;
- `conclusion_code` parmi : `connexion_satisfaisante`, `degradation_probable_wifi`, `degradation_probable_connexion`, `latence_anormale`, `resultat_insuffisant`, `test_invalide_ou_serveur_indisponible`, `anomalie_probable_serveur_mesure` ;
- `hypotheses[]` : uniquement des causes possibles, avec `code`, `label`, `confidence`, `evidence[]` ;
- `limitations[]` : éléments qui empêchent de conclure ou réduisent la portée ;
- `observed_values` ;
- `recommendations[]` ;
- `engine_version` ;
- `confidence` ;
- `disclaimer` rappelant qu'il s'agit d'une mesure de bout en bout depuis le téléphone.

`resultat_insuffisant` n'est pas une hypothèse. `perte_de_paquets` n'est pas produite tant que l'indicateur reste non disponible. Plusieurs causes possibles peuvent coexister.

## 6. Signalements

| Méthode | Chemin | Phase | Notes |
| --- | --- | --- | --- |
| POST | `/reports` | 5 | Implémenté : création transactionnelle, index unique partiel, `409` si doublon ouvert. |
| GET | `/reports` | 2-5 | Lecture isolée. Support limité à sa zone. |
| GET | `/reports/{id}` | 2-5 | 404 hors périmètre |
| POST | `/reports/{id}/comments` | 5 | Implémenté. Commentaire interne jamais renvoyé à l'abonné. |
| POST | `/reports/{id}/attachments` | 5 | Implémenté : 5 Mo par fichier, MIME réel et magic bytes, nom serveur. |
| GET | `/reports/{id}/attachments/{attachment}` | 2-5 | Téléchargement authentifié, contrôle revérifié à chaque requête. |
| POST | `/reports/{id}/reopen` | 5 | Implémenté : une réouverture, sous 7 jours. |
| GET | `/operator/reports` | 5 | Implémenté : file de zone ; non affectés réservés à `reports.read.all`. |
| PATCH | `/operator/reports/{id}` | 5 | Implémenté : qualification et statut, événement atomique. |
| POST | `/operator/reports/{id}/assign-zone` | 5 | Implémenté : affectation par rôle global, tracée. |
| GET | `/notifications` | 5 | Implémenté : notifications in-app. |
| POST | `/notifications/{id}/read` | 5 | Implémenté. |

Statuts : `nouveau`, `en_attente_de_qualification`, `en_cours_analyse`, `en_investigation`, `resolu`, `rejete`, `cloture`.

### 6.1. Isolation entre abonnés

Précision validée par Martial :

- un abonné ne lit que ses propres signalements ;
- un commentaire interne n'est jamais renvoyé à l'abonné ;
- une pièce jointe n'est accessible qu'au titulaire du signalement ou à un rôle support autorisé ;
- un accès à la ressource d'un autre abonné renvoie `404`, pour ne pas révéler son existence.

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
| GET | `/operator/alerts` | 6 | Implémenté : agrégats de zone, isolation géographique |
| GET | `/operator/alerts/{id}` | 6 | Implémenté : observations, preuves agrégées, événements |
| POST | `/operator/alerts/{id}/confirm` | 6 | Implémenté : qualification humaine, jamais automatique |
| POST | `/operator/alerts/{id}/reject` | 6 | Implémenté : motif `reason` obligatoire |
| POST | `/operator/alerts/{id}/assign` | 7 | Ajout proposé |
| POST | `/operator/alerts/{id}/comments` | 7 | Ajout proposé |
| POST | `/operator/alerts/{id}/to-incident` | B | Transformation d'une alerte confirmée en incident |
| GET | `/operator/incidents` | B | |
| POST | `/operator/incidents` | B | Création manuelle, distincte de la transformation d'alerte |
| GET | `/operator/incidents/{id}` | B | |
| POST | `/operator/incidents/{id}/assign` | B | Attribution à un opérateur actif de la zone |
| POST | `/operator/incidents/{id}/comments` | B | Commentaire interne |
| POST | `/operator/incidents/{id}/transition` | B | Transition de statut |
| POST | `/operator/incidents/{id}/publish` | B | Publication |
| POST | `/operator/incidents/{id}/unpublish` | B | Dépublication |
| POST | `/operator/incidents/{id}/reports` | B | Rattachement manuel d'un signalement |
| GET | `/operator/analytics` | 7 | |
| GET | `/operator/map` | 7 | Agrégats de zone, pas de coordonnées personnelles par défaut |
| GET | `/operator/reports` | 5-7 | Ajout proposé pour l'agent support |
| GET | `/operator/predictions` | 8 | Ajout proposé, séparé des alertes confirmées |

Les prédictions ne sont pas mélangées aux alertes et incidents confirmés.

### 8.1. Création manuelle d'incident et transformation d'alerte

Précision validée par Martial. Les deux actions restent distinctes.

**Création manuelle** — `POST /operator/incidents`

- réservée au superviseur et à l'administrateur ;
- `origin=manual` ;
- ne part pas d'une alerte ;
- sert à ouvrir un incident déjà connu de l'équipe.

**Transformation d'alerte** — `POST /operator/alerts/{id}/to-incident`

- réservée au superviseur et à l'administrateur, après confirmation de l'alerte ;
- l'analyste ne transforme pas une alerte ; l'agent support non plus ;
- `origin=alert` ;
- `source_alert_id` obligatoire ;
- une alerte non confirmée ne peut pas devenir un incident.

**Écart validé par rapport à la proposition initiale**

`PUT /operator/incidents/{id}` et `POST /operator/incidents/{id}/events` ne sont pas exposés. Les changements passent par des actions dédiées. Le serveur écrit seul `incident_events`.

**Prévention des doublons**

- une alerte ne peut alimenter qu'un seul incident (`source_alert_id` unique, `incident_alerts.alert_id` unique) ;
- une seconde transformation de la même alerte renvoie `409 conflict` et l'identifiant de l'incident existant ;
- un incident manuel ne peut pas réutiliser une alerte déjà liée.

**Attribution**

`POST /operator/incidents/{id}/assign` n'accepte qu'un opérateur actif (`operator.access`) ayant accès à la zone de l'incident. Un abonné, un compte inactif ou un opérateur d'une autre zone est refusé en `422`.

**Mise à jour d'une base existante**

`php artisan migrate` applique aussi la migration de données des permissions incidents. `migrate:fresh` ne doit pas être utilisé sur une base déjà peuplée.

## 9. Administration

| Méthode | Chemin | Phase |
| --- | --- | --- |
| GET | `/admin/users` | 2 |
| POST | `/admin/users` | 2 |
| PUT | `/admin/users/{id}` | 2 |
| GET | `/admin/zones` | 2 |
| POST | `/admin/zones` | 2 |
| GET | `/admin/audit-logs` | 2 |
| GET | `/admin/test-servers` | 3 | Implémenté |
| POST | `/admin/test-servers` | 3 | Implémenté |
| GET | `/admin/diagnosis-settings` | 4 | Implémenté |
| PUT | `/admin/diagnosis-settings` | 4 | Implémenté |
| GET | `/admin/roles` | 2 |

Les endpoints serveurs, paramètres et rôles sont des ajouts proposés, nécessaires au rôle administrateur du document 2.

## 10. Notifications abonné et incidents publiés

| Méthode | Chemin | Phase |
| --- | --- | --- |
| GET | `/notifications` | 5 |
| POST | `/notifications/{id}/read` | 5 |
| GET | `/zones/{id}/published-incidents` | 2-7 |

### 10.1. Accès aux incidents publiés par zone

Précision validée par Martial :

- un abonné ne lit que les incidents publiés de **sa** zone choisie ;
- une autre zone renvoie `404` ;
- un incident non publié n'apparaît jamais dans cette liste ;
- les rôles opérateur autorisés peuvent consulter une zone demandée, sans exposer d'identité d'abonné.

En Phase 2, la route existe et le contrôle de zone est testé. Aucun incident de démonstration n'est présenté comme un événement réel.

## 11. Serveur de mesure

Ce serveur Go n'est pas préfixé par `/api/v1` Laravel. Port local : `8085`. Il n'accède pas à PostgreSQL.

| Méthode | Chemin | Auth | Rôle |
| --- | --- | --- | --- |
| GET | `/health` | Non, limité | Disponibilité |
| GET | `/config` | Jeton de mesure | Limites, variation du temps de réponse HTTP, perte de paquets |
| GET | `/ping` | Jeton de mesure | Échantillon RTT HTTP |
| GET | `/download` | Jeton de mesure | Flux descendant |
| POST | `/upload` | Jeton de mesure | Flux montant |

### 11.1. Format du jeton temporaire

Le jeton est distinct des jetons Flutter Sanctum et des cookies du dashboard.

```
mct1.<payload_base64url>.<signature_base64url>
```

- `payload_base64url` : JSON UTF-8 encodé en Base64 URL sans padding ;
- `signature_base64url` : HMAC-SHA256 de la chaîne `mct1.<payload_base64url>` avec `MEASUREMENT_TOKEN_SECRET`, puis Base64 URL sans padding.

Champs du payload :

| Champ | Rôle |
| --- | --- |
| `v` | Version du format, `1` |
| `sid` | Identifiant de session |
| `uid` | Identifiant utilisateur |
| `srv` | Identifiant du serveur de mesure |
| `scp` | Périmètre : `config`, `ping`, `download`, `upload` |
| `iat` | Émission, Unix secondes |
| `exp` | Expiration, Unix secondes |
| `jti` | Identifiant unique du jeton |
| `mdb` | Volume descendant maximal, octets |
| `mub` | Volume montant maximal, octets |
| `mds` | Durée maximale d'un transfert, secondes |

Laravel stocke uniquement `SHA-256` du jeton. Go vérifie la signature, l'expiration, le périmètre, puis applique les limites de volume, de durée, de concurrence et de fréquence.

Le secret `MEASUREMENT_TOKEN_SECRET` est identique dans `backend/.env` et `measurement/.env`. Il n'est jamais versionné. Le dépôt GitHub est public.

Le serveur refuse un jeton absent, mal formé, mal signé, expiré ou hors périmètre. Il ne stocke pas le diagnostic.

### 11.2. Honnêteté des indicateurs

- débit descendant et montant : octets réellement transférés divisés par la durée observée ;
- latence : médiane des temps de réponse HTTP `/ping` ;
- variation du temps de réponse HTTP : moyenne des écarts absolus entre temps de réponse HTTP successifs. Indicateur complémentaire, distinct d'un jitter réseau ICMP/UDP ;
- perte de paquets : **non disponible**. HTTP/TCP ne permet pas de l'établir. Aucune déduction n'est faite à partir des échanges HTTP/TCP. L'API enregistre `packet_loss_available=false` et le libellé `non disponible`.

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

Comptes seedés, fictifs, usage local uniquement :

| Rôle | E-mail |
| --- | --- |
| Abonné, zone nord fictive | `abonne.demo@example.test` |
| Abonné, zone sud fictive | `abonne.sud.demo@example.test` |
| Agent support | `support.demo@example.test` |
| Analyste | `analyste.demo@example.test` |
| Superviseur | `superviseur.demo@example.test` |
| Administrateur | `admin.demo@example.test` |

Le mot de passe local est lu dans `DEMO_ACCOUNT_PASSWORD`. Il n'est pas un secret de production.

## 14. Santé du socle

Le prompt de lancement exige qu'aucun endpoint ne soit non protégé. Les exceptions documentées sont volontaires et étroites.

| Méthode | Chemin | Auth | Protection |
| --- | --- | --- | --- |
| GET | `/api/v1/health` | Non | Endpoint minimal, aucune donnée sensible, limitation de débit |
| POST | `/api/v1/auth/register` | Non | Inscription, validation, limitation de débit |
| POST | `/api/v1/auth/login` | Non | Connexion, limitation de débit |
| POST | `/api/v1/auth/forgot-password` | Non | Message générique, limitation de débit |
| POST | `/api/v1/auth/reset-password` | Non | Jeton de reset, limitation de débit |
| GET | `/sanctum/csrf-cookie` | Non | Cookie CSRF du dashboard |
| GET | `/api/v1/meta` | Sanctum | Refus `401` sans authentification |

Pourquoi `health` reste public :

- il ne renvoie ni secret, ni configuration interne, ni donnée personnelle ;
- il sert uniquement à prouver que les composants communiquent ;
- il est limité à `HEALTH_RATE_LIMIT_PER_MINUTE` requêtes par minute et par adresse, 30 par défaut.

Si la base ou PostGIS ne répond pas, le statut HTTP est `503` et `data.status` vaut `degraded`.

`GET /api/v1/meta`, une fois authentifié, renvoie la version d'API, la phase 5, les modes d'authentification, le mode démonstration et un rappel qu'il n'y a aucune intégration Moov Africa.
