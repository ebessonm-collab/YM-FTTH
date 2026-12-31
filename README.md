# Moov Connect AI

Plateforme de diagnostic, de suivi et d'aide à l'analyse de l'expérience de connexion des abonnés fibre.

- **Produit :** Moov Connect AI
- **Dépôt :** [ebessonm-collab/YM-FTTH](https://github.com/ebessonm-collab/YM-FTTH)
- **Contexte :** Concours Moov Application 2027 — Moov Africa Côte d'Ivoire
- **État :** Phases 0 à 6 fusionnées. L'audit global de finalisation est fusionné (PR #13). La Phase A est fusionnée (PR #14). La Phase B est implémentée et en revue sur la PR #15, non fusionnée.

Ce prototype doit fonctionner avec des données de démonstration. Il n'est pas une intégration aux systèmes de Moov Africa. Aucune donnée réelle de l'opérateur n'est inventée ici.

## Objectifs

- Aider l'abonné à mesurer sa connexion et à comprendre des causes probables.
- Proposer des recommandations compréhensibles.
- Permettre le signalement et le suivi d'un problème.
- Détecter des anomalies communes à plusieurs abonnés d'une même zone.
- Donner aux équipes une vue consolidée : alertes, carte, incidents, analyses.
- Introduire plus tard une analyse prédictive, avec ses limites affichées.

Chaîne de succès visée :

Mesure → Diagnostic → Recommandation → Signalement → Corrélation collective → Alerte → Incident.

## Architecture résumée

- Application mobile Flutter pour l'abonné.
- API Laravel, monolithe modulaire.
- PostgreSQL + PostGIS.
- Dashboard Vue.js pour les équipes.
- Serveur de mesure Go distinct, Docker, port `8085` : le trafic de test ne transite pas par Laravel.
- Moteur Python plus tard, pour l'analyse, la corrélation avancée et la prédiction.

Détail : [docs/01-architecture.md](docs/01-architecture.md).

## Structure du dépôt

```
YM-FTTH/
├── backend/            API Laravel 13
├── mobile/             Application Flutter, Android d'abord
├── web-dashboard/      Dashboard Vue.js 3
├── analytics/          Moteur Python — phases d'analyse
├── measurement/        Serveur de mesure Go — Phase 3
├── infra/              Docker Compose PostgreSQL + PostGIS
├── data/               Jeux de démonstration simulés
├── docs/               Documentation
├── scripts/            Scripts d'aide Windows et bash
├── .editorconfig
├── .gitignore
└── README.md
```

## Documentation

| Document | Contenu |
| --- | --- |
| [docs/00-dossier-de-lancement.md](docs/00-dossier-de-lancement.md) | Dossier de lancement source |
| [docs/00b-prompt-de-lancement.md](docs/00b-prompt-de-lancement.md) | Prompt de lancement de Martial |
| [docs/01-architecture.md](docs/01-architecture.md) | Architecture cible |
| [docs/02-environnements.md](docs/02-environnements.md) | Environnements et variables |
| [docs/03-conventions.md](docs/03-conventions.md) | Conventions de travail |
| [docs/04-contrats-api.md](docs/04-contrats-api.md) | Contrats API |
| [docs/05-ambiguites-et-risques.md](docs/05-ambiguites-et-risques.md) | Ambiguïtés, risques, décisions |
| [docs/06-suivi-fonctionnalites.md](docs/06-suivi-fonctionnalites.md) | Suivi par phase |
| [docs/07-analyse-critique.md](docs/07-analyse-critique.md) | Analyse critique et vision reformulée |
| [docs/08-modules-et-dependances.md](docs/08-modules-et-dependances.md) | Modules et dépendances |
| [docs/09-modele-conceptuel.md](docs/09-modele-conceptuel.md) | Modèle conceptuel |
| [docs/10-plan-et-criteres-acceptation.md](docs/10-plan-et-criteres-acceptation.md) | Plan et critères de chaque phase |
| [docs/11-conception-moteur-diagnostic.md](docs/11-conception-moteur-diagnostic.md) | Conception validée du moteur de diagnostic |
| [docs/12-conception-signalements.md](docs/12-conception-signalements.md) | Conception validée des signalements |
| [docs/13-fondations-correlation-phase-6.md](docs/13-fondations-correlation-phase-6.md) | Fondations Phase 6 PR A, détection non activée |
| [docs/14-moteur-correlation-phase-6.md](docs/14-moteur-correlation-phase-6.md) | Moteur de corrélation et règle simulé/réel |
| [docs/15-audit-global-et-plan-de-finalisation.md](docs/15-audit-global-et-plan-de-finalisation.md) | Audit global et plan de finalisation |
| [docs/comptes-rendus/phase-a.md](docs/comptes-rendus/phase-a.md) | Compte rendu Phase A |
| [docs/comptes-rendus/phase-5.md](docs/comptes-rendus/phase-5.md) | Compte rendu Phase 5 |
| [docs/comptes-rendus/phase-0.md](docs/comptes-rendus/phase-0.md) | Compte rendu Phase 0 |
| [docs/comptes-rendus/phase-1.md](docs/comptes-rendus/phase-1.md) | Compte rendu Phase 1 |
| [docs/comptes-rendus/phase-2.md](docs/comptes-rendus/phase-2.md) | Compte rendu Phase 2 |
| [docs/comptes-rendus/phase-3.md](docs/comptes-rendus/phase-3.md) | Compte rendu Phase 3 |
| [docs/comptes-rendus/phase-4-preparation.md](docs/comptes-rendus/phase-4-preparation.md) | Compte rendu préparation Phase 4 |
| [docs/comptes-rendus/phase-4.md](docs/comptes-rendus/phase-4.md) | Compte rendu Phase 4 |
| [docs/comptes-rendus/phase-5-preparation.md](docs/comptes-rendus/phase-5-preparation.md) | Compte rendu préparation Phase 5 |

## État d'avancement

**Phase 0 — faite :** cadrage, documentation, arborescence.

**Phase 1 — faite :** Laravel 13, Vue.js, Flutter, PostgreSQL + PostGIS, `GET /api/v1/health` public minimal, `GET /api/v1/meta` protégé par Sanctum, dashboard et mobile qui lisent la santé.

**Phase 2 — faite :** schéma métier initial, inscription, connexion Flutter par jeton, connexion dashboard par cookies Sanctum, rôles, permissions, profil et consentements.

**Phase 3 — faite :** serveur de mesure Go dans Docker, sessions de test, jetons temporaires, collecte réelle, enregistrement et historique abonné.

**Phase 4 — faite :** moteur de diagnostic Laravel, règles R1 à R10, confiance explicable, `GET /api/v1/tests/{id}/diagnosis`, affichage Flutter et consultation dashboard en lecture seule.

**Phase 5 — faite :** cycle de vie des signalements, feedback diagnostic, liste opérateur des tests, notifications in-app. Voir [docs/comptes-rendus/phase-5.md](docs/comptes-rendus/phase-5.md).

**Phase 6 — faite :** corrélation collective, épisodes candidats, qualification humaine, dashboard minimal des alertes. Voir [docs/14-moteur-correlation-phase-6.md](docs/14-moteur-correlation-phase-6.md) et [docs/comptes-rendus/phase-6-pr-d.md](docs/comptes-rendus/phase-6-pr-d.md).

**Audit global — fait :** état du dépôt et plan de finalisation. Voir [docs/15-audit-global-et-plan-de-finalisation.md](docs/15-audit-global-et-plan-de-finalisation.md).

**Phase A — faite :** nature simulée ou réelle d'un épisode immuable. Un changement de nature clôt l'ancien épisode avec `source_changed`. Un nouvel épisode `a_qualifier` n'est ouvert que si l'autre périmètre satisfait indépendamment les seuils. Si l'autre périmètre reste sous le seuil, aucun nouvel épisode n'est ouvert. Le planificateur reste désactivé par défaut. Voir [docs/comptes-rendus/phase-a.md](docs/comptes-rendus/phase-a.md).

**Phase B — faite dans cette branche, en attente de revue :** cycle de vie des incidents, sans création automatique. L'analyste ne transforme pas d'alerte. Voir [docs/16-conception-incidents-phase-b.md](docs/16-conception-incidents-phase-b.md) et [docs/comptes-rendus/phase-b.md](docs/comptes-rendus/phase-b.md).

Le suivi détaillé est dans [docs/06-suivi-fonctionnalites.md](docs/06-suivi-fonctionnalites.md).

## Prérequis Windows

Poste de référence : Windows, VS Code, projets dans `D:\PROJETS`, PHP 8.5.

- Git
- PHP 8.5 avec `pdo_pgsql`, `pgsql`, `openssl`, `mbstring`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`
- Composer 2
- Node.js 22.18+ ou 24.12+ (LTS recommandé)
- Flutter SDK 3.50+ et Android Studio / SDK
- Python 3.12 ou plus récent, utile plus tard pour `analytics/`
- Docker Desktop, pour PostgreSQL + PostGIS et le serveur de mesure Go
- WSL2 Ubuntu, pour lancer le serveur de mesure avec Docker Compose
- Go 1.22+, seulement si le serveur de mesure est lancé hors Docker

## Installation et lancement pas à pas

### Cloner le dépôt

```powershell
cd D:\PROJETS
git clone https://github.com/ebessonm-collab/YM-FTTH.git
cd YM-FTTH
```

### Préparer le socle

```powershell
cd D:\PROJETS\YM-FTTH
powershell -ExecutionPolicy Bypass -File .\scripts\setup-local.ps1
```

Ou manuellement :

```powershell
cd D:\PROJETS\YM-FTTH\infra
copy .env.example .env
docker compose up -d

cd D:\PROJETS\YM-FTTH\backend
copy .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed

cd D:\PROJETS\YM-FTTH\web-dashboard
copy .env.example .env
npm install
```

### Lancer les composants

Dans trois terminaux :

```powershell
cd D:\PROJETS\YM-FTTH\backend
php artisan serve --host=127.0.0.1 --port=8000
```

```powershell
cd D:\PROJETS\YM-FTTH\web-dashboard
npm run dev
```

```powershell
cd D:\PROJETS\YM-FTTH\mobile
flutter pub get
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1 --dart-define=MEASUREMENT_BASE_URL=http://10.0.2.2:8085
```

Vérifications :

- API : [http://127.0.0.1:8000/api/v1/health](http://127.0.0.1:8000/api/v1/health)
- Dashboard : [http://127.0.0.1:5173](http://127.0.0.1:5173)
- Sur téléphone physique, remplacer `10.0.2.2` par l'adresse IP locale du PC.

Tests :

```powershell
cd D:\PROJETS\YM-FTTH\backend
php artisan test

cd D:\PROJETS\YM-FTTH\web-dashboard
npm run build

cd D:\PROJETS\YM-FTTH\mobile
flutter analyze
flutter test
```

Les tests backend exigent PostgreSQL + PostGIS et la base `moov_connect_test`.

```powershell
cd D:\PROJETS\YM-FTTH\measurement
go test ./...
```

## Serveur de mesure Go sous WSL2 Ubuntu

Martial développe sous Windows avec WSL2 Ubuntu, Docker et VS Code. Le serveur de mesure se lance depuis Ubuntu, pas depuis PowerShell.

### Installation

Dans Ubuntu WSL2 :

```bash
cd /mnt/d/PROJETS/YM-FTTH/measurement
cp .env.example .env
openssl rand -hex 32
```

Copier la valeur générée dans `MEASUREMENT_TOKEN_SECRET` de `measurement/.env` **et** de `backend/.env`. Ne jamais committer ces fichiers. Le dépôt GitHub est public.

Dans `backend/.env` :

```
MEASUREMENT_BASE_URL=http://127.0.0.1:8085
MEASUREMENT_PUBLIC_BASE_URL=http://127.0.0.1:8085
```

Puis :

```powershell
cd D:\PROJETS\YM-FTTH\backend
php artisan migrate --seed
```

### Démarrage

```bash
cd /mnt/d/PROJETS/YM-FTTH/measurement
docker compose up -d --build
docker compose ps
curl http://127.0.0.1:8085/health
```

Équivalent PowerShell, si Docker Desktop est disponible :

```powershell
powershell -ExecutionPolicy Bypass -File D:\PROJETS\YM-FTTH\scripts\start-measurement.ps1
```

### Arrêt

```bash
cd /mnt/d/PROJETS/YM-FTTH/measurement
docker compose down
```

### Logs

```bash
cd /mnt/d/PROJETS/YM-FTTH/measurement
docker compose logs -f
```

### Ports

| Service | Port |
| --- | --- |
| API Laravel | 8000 |
| Dashboard | 5173 |
| Serveur de mesure Go | 8085 |
| PostgreSQL | 5432 |

### Variables d'environnement

Voir `measurement/.env.example` et `backend/.env.example`. Les plus importantes :

- `MEASUREMENT_TOKEN_SECRET` : secret partagé Laravel / Go
- `MEASUREMENT_PORT=8085`
- `MEASUREMENT_TOKEN_TTL_MINUTES=15`
- `MEASUREMENT_PUBLIC_BASE_URL` : URL vue par le téléphone
- limites de volume, durée, concurrence et fréquence

### Accès depuis l'émulateur Android

`127.0.0.1` désigne l'émulateur lui-même. Utiliser `10.0.2.2` :

```powershell
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1 --dart-define=MEASUREMENT_BASE_URL=http://10.0.2.2:8085
```

Pour que l'émulateur joigne Laravel, lancer l'API sur toutes les interfaces :

```powershell
php artisan serve --host=0.0.0.0 --port=8000
```

Dans `backend/.env`, `MEASUREMENT_PUBLIC_BASE_URL=http://10.0.2.2:8085`, puis `php artisan migrate --seed`.

### Accès depuis un téléphone physique sur le même réseau local

1. Lire l'adresse IP locale du PC Windows (`ipconfig`).
2. Autoriser les ports 8000 et 8085 dans le pare-feu Windows.
3. Lancer Laravel avec `--host=0.0.0.0`.
4. Définir `MEASUREMENT_PUBLIC_BASE_URL=http://IP_LOCALE:8085`.
5. Lancer Flutter avec `API_BASE_URL=http://IP_LOCALE:8000/api/v1` et `MEASUREMENT_BASE_URL=http://IP_LOCALE:8085`.

Le téléphone, l'émulateur et le PC n'utilisent pas la même URL. Ne pas laisser `localhost` dans la configuration mobile.

| Client | API | Mesure |
| --- | --- | --- |
| Émulateur Android | `http://10.0.2.2:8000/api/v1` | `http://10.0.2.2:8085` |
| Téléphone physique | `http://IP_LOCALE_DU_PC:8000/api/v1` | `http://IP_LOCALE_DU_PC:8085` |

En production, l'API et le serveur de mesure sont publiés en HTTPS. HTTP en clair reste réservé au développement local. `MEASUREMENT_PUBLIC_BASE_URL` doit alors être l'URL HTTPS vue par le téléphone.

### Comptes de démonstration locaux

Ces comptes sont fictifs, seedés uniquement en local, et distincts des comptes réels. Le mot de passe local est `DEMO_ACCOUNT_PASSWORD` dans `backend/.env`. La valeur d'exemple `DemoLocalOnly-2026!` ne doit servir que sur la machine de développement. Elle n'est pas un secret de production et ne doit pas être réutilisée ailleurs.

| Rôle | E-mail local |
| --- | --- |
| Abonné, zone nord fictive | `abonne.demo@example.test` |
| Abonné, zone sud fictive | `abonne.sud.demo@example.test` |
| Agent support | `support.demo@example.test` |
| Analyste | `analyste.demo@example.test` |
| Superviseur | `superviseur.demo@example.test` |
| Administrateur | `admin.demo@example.test` |

Le dashboard refuse les comptes abonnés. L'application mobile est destinée aux abonnés.

## Règles de démonstration

- Un test depuis le téléphone n'est pas une mesure officielle de Moov.
- Une hypothèse n'est pas une panne confirmée.
- La perte de paquets reste « non disponible » tant qu'une méthode UDP ou ICMP fiable n'existe pas.
- La variation du temps de réponse HTTP n'est pas un jitter réseau au sens strict.
- Le SSID et le BSSID ne sont pas collectés.
- Une donnée simulée est affichée comme simulée.
- Signalement, alerte et incident restent distincts.
- `GET /api/v1/health` reste public, minimal et limité en débit. Les routes publiques d'authentification sont limitées. Le reste de l'API exige Sanctum.
- Flutter utilise un jeton Bearer. Le dashboard utilise un cookie de session, jamais `localStorage`.
