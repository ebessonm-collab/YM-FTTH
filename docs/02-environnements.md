# Environnements — Moov Connect AI

**Phase :** 0 — Cadrage  
**Public :** Martial Ebesson, développement local Windows + VS Code, clone GitHub du dépôt `ebessonm-collab/YM-FTTH`

Les commandes d'installation des frameworks appartiennent à la Phase 1. Ce document fixe les environnements, les variables et les fichiers d'exemple.

## 1. Environnements prévus

| Nom | Code | Usage | Données | Statut Phase 0 |
| --- | --- | --- | --- | --- |
| Local | `local` | Machine de Martial, `D:\PROJETS` | Base locale, jeux simulés | Documenté, PostgreSQL préparable via Docker |
| Démonstration | `demo` | Soutenance du concours | Uniquement données fictives identifiées comme simulées | À définir avant la Phase 9 |
| Futur autorisé | `integration` | Intégration ultérieure avec des systèmes Moov Africa, seulement avec un accès autorisé | Données réelles uniquement si l'accès est accordé | Hors périmètre du prototype |

Aucun environnement actuel n'est une intégration opérateur.

## 2. Poste local de référence

- Système : Windows
- Éditeur : VS Code
- Projets : `D:\PROJETS`
- PHP local annoncé : 8.5
- Dépôt : clone depuis GitHub, par exemple `D:\PROJETS\YM-FTTH`

Prérequis prévus pour la Phase 1, à installer avant de générer les squelettes :

| Outil | Usage | Note |
| --- | --- | --- |
| Git | Clone et branches | Déjà nécessaire pour récupérer le dépôt |
| PHP 8.5 | Laravel | Compatible avec Laravel 13, qui demande PHP 8.3 minimum |
| Composer 2 | Dépendances PHP | |
| Extensions PHP | `pdo_pgsql`, `pgsql`, `openssl`, `mbstring`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo` | `pdo_pgsql` est indispensable pour PostgreSQL |
| Node.js LTS | Vue.js et outillage | Version LTS à figer en Phase 1 |
| Flutter SDK | Application mobile | Cible Android prioritaire pour la démo locale |
| Android Studio / SDK | Émulateur ou appareil | |
| Python 3.12+ | Moteur analytique | Usage réel à partir des phases d'analyse |
| Docker Desktop | PostgreSQL + PostGIS | Recommandé ; une installation native reste possible |
| VS Code | Édition | Extensions PHP, Flutter, Vue, Python, EditorConfig |

Versions vérifiées pendant la Phase 1 sur l'environnement d'agent Linux, à confirmer sur le poste Windows de Martial :

- PHP 8.5.14
- Composer 2.11.4
- Laravel Framework 13.50.0
- Node.js 24.24.0, compatible avec le dashboard dont le moteur demande `^22.18.0 || >=24.12.0`
- Flutter 3.50.4, Dart 3.14.4
- Python 3.12.3
- PostgreSQL 16 + PostGIS 3.7 via l'image `postgis/postgis:16-3.7`

## 3. Services locaux prévus

| Service | URL locale prévue | Phase d'apparition |
| --- | --- | --- |
| PostgreSQL + PostGIS | `127.0.0.1:5432` | Préparé en Phase 0, utilisé en Phase 1 |
| API Laravel | `http://127.0.0.1:8000` | Phase 1 |
| Dashboard Vue.js | `http://127.0.0.1:5173` | Phase 1 |
| Serveur de mesure Go | `http://127.0.0.1:8085` | Phase 3 |
| Moteur Python | `http://127.0.0.1:8090` | Lorsque FastAPI sera nécessaire |
| Mail local | journal Laravel ou Mailpit | Phase 2, réinitialisation du mot de passe |

Sur l'émulateur Android, `127.0.0.1` désigne l'émulateur lui-même. L'application Flutter utilise `10.0.2.2` pour joindre l'API (`8000`) et le serveur de mesure (`8085`) de la machine Windows. Sur un téléphone physique, il faut l'adresse IP locale du PC. Martial lance le serveur de mesure depuis WSL2 Ubuntu avec Docker Compose.

Décision confirmée par Martial après la Phase 3 :

| Client | API Laravel | Serveur de mesure |
| --- | --- | --- |
| PC / navigateur | `http://127.0.0.1:8000` | `http://127.0.0.1:8085` |
| Émulateur Android | `http://10.0.2.2:8000/api/v1` | `http://10.0.2.2:8085` |
| Téléphone physique, même réseau | `http://IP_LOCALE_DU_PC:8000/api/v1` | `http://IP_LOCALE_DU_PC:8085` |

En production, toutes ces URL passent en HTTPS. HTTP en clair reste limité au développement local. `MEASUREMENT_PUBLIC_BASE_URL` doit alors être l'URL HTTPS vue par le téléphone.

## 4. Fichiers d'environnement

Les secrets ne sont jamais commités. Chaque composant a un fichier d'exemple :

| Composant | Fichier d'exemple | Copie locale |
| --- | --- | --- |
| Base Docker | [infra/.env.example](../infra/.env.example) | `infra/.env` |
| API Laravel | [backend/.env.example](../backend/.env.example) | `backend/.env` après création du projet |
| Dashboard | [web-dashboard/.env.example](../web-dashboard/.env.example) | `web-dashboard/.env` |
| Mobile | [mobile/.env.example](../mobile/.env.example) | `mobile/.env` ou `--dart-define` |
| Mesure | [measurement/.env.example](../measurement/.env.example) | `measurement/.env` |
| Analytique | [analytics/.env.example](../analytics/.env.example) | `analytics/.env` |

Les fichiers `.env` sont ignorés par Git.

## 5. Variables

### 5.1. Communes

| Variable | Rôle |
| --- | --- |
| `APP_ENV` | `local`, `demo` ou `integration` |
| `APP_DEBUG` | `true` en local uniquement |
| `APP_URL` | URL publique du composant |
| `DEMO_MODE` | `true` tant que le prototype fonctionne avec des données de démonstration |

Quand `DEMO_MODE=true`, les réponses et les écrans doivent pouvoir signaler qu'une donnée est simulée.

### 5.2. PostgreSQL

| Variable | Rôle |
| --- | --- |
| `POSTGRES_DB` | Nom de la base |
| `POSTGRES_USER` | Utilisateur |
| `POSTGRES_PASSWORD` | Mot de passe local, à changer |
| `POSTGRES_PORT` | Port publié, défaut `5432` |
| `DB_HOST` | `127.0.0.1` en local hors Docker réseau interne |
| `DB_CONNECTION` | `pgsql` |

### 5.3. Laravel

| Variable | Rôle |
| --- | --- |
| `APP_KEY` | Clé générée par `php artisan key:generate` en Phase 1 |
| `SANCTUM_STATEFUL_DOMAINS` | Domaines du dashboard en cookies Sanctum |
| `DEMO_ACCOUNT_PASSWORD` | Mot de passe local des comptes seedés, jamais un secret de production |
| `SESSION_HTTP_ONLY` | `true`, cookie de session inaccessible au JavaScript |
| `SESSION_SECURE_COOKIE` | `false` en local HTTP, `true` en production HTTPS |
| `MEASUREMENT_TOKEN_TTL_MINUTES` | Durée du jeton de session de mesure |
| `MEASUREMENT_TOKEN_SECRET` | Secret HMAC partagé avec le serveur Go, hors Git |
| `MEASUREMENT_PUBLIC_BASE_URL` | URL du serveur de mesure vue par le téléphone |
| `DIAGNOSIS_RULESET_VERSION` | Version du moteur de règles |
| `CORRELATION_MIN_DISTINCT_SUBSCRIBERS` | Valeur initiale de démo : `3` |
| `CORRELATION_WINDOW_MINUTES` | Fenêtre temporelle configurable |

### 5.4. Clients

| Variable | Rôle |
| --- | --- |
| `VITE_API_BASE_URL` | Base de l'API pour Vue.js, suffixe `/api/v1` |
| `API_BASE_URL` | Base de l'API pour Flutter |
| `MEASUREMENT_BASE_URL` | URL du serveur de mesure, distincte de l'API |

## 6. Démarrage de la base, dès la Phase 0

Prérequis : Docker Desktop démarré.

Dans PowerShell :

```powershell
cd D:\PROJETS\YM-FTTH\infra
copy .env.example .env
docker compose up -d
docker compose ps
```

Vérification :

```powershell
docker compose exec postgres pg_isready -U moov -d moov_connect
```

Arrêt sans supprimer les données :

```powershell
docker compose down
```

Ces commandes préparent uniquement la base. Elles ne lancent pas encore Laravel, Flutter ou Vue.js.

## 7. Environnement de démonstration

L'hébergement de la démo n'est pas choisi. Contraintes déjà connues :

- HTTPS obligatoire hors machine locale, y compris pour l'API et le serveur de mesure ;
- serveur de mesure joignable par les téléphones de démonstration ;
- jeux de données fictifs, jamais présentés comme des observations Moov Africa ;
- comptes de démonstration séparés ;
- sauvegarde de la base avant la soutenance.

Le choix d'hébergement est une décision ouverte, voir [05-ambiguites-et-risques.md](05-ambiguites-et-risques.md).

## 8. Environnement futur

Une intégration avec des données de routeur, d'ONT ou de supervision réseau n'aura lieu que si un accès autorisé existe. Le prototype doit fonctionner sans cet accès.
