# Moov Connect AI

Plateforme de diagnostic, de suivi et d'aide à l'analyse de l'expérience de connexion des abonnés fibre.

- **Produit :** Moov Connect AI
- **Dépôt :** [ebessonm-collab/YM-FTTH](https://github.com/ebessonm-collab/YM-FTTH)
- **Contexte :** Concours Moov Application 2027 — Moov Africa Côte d'Ivoire
- **État :** Phase 2 terminée (authentification, rôles, permissions et schéma métier initial). Les mesures réelles et le diagnostic ne sont pas encore implémentés.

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
- Serveur de mesure distinct : le trafic de test ne transite pas par Laravel.
- Moteur Python plus tard, pour l'analyse, la corrélation avancée et la prédiction.

Détail : [docs/01-architecture.md](docs/01-architecture.md).

## Structure du dépôt

```
YM-FTTH/
├── backend/            API Laravel 13
├── mobile/             Application Flutter, Android d'abord
├── web-dashboard/      Dashboard Vue.js 3
├── analytics/          Moteur Python — phases d'analyse
├── measurement/        Serveur de mesure — Phase 3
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
| [docs/comptes-rendus/phase-0.md](docs/comptes-rendus/phase-0.md) | Compte rendu Phase 0 |
| [docs/comptes-rendus/phase-1.md](docs/comptes-rendus/phase-1.md) | Compte rendu Phase 1 |
| [docs/comptes-rendus/phase-2.md](docs/comptes-rendus/phase-2.md) | Compte rendu Phase 2 |

## État d'avancement

**Phase 0 — faite :** cadrage, documentation, arborescence.

**Phase 1 — faite :** Laravel 13, Vue.js, Flutter, PostgreSQL + PostGIS, `GET /api/v1/health` public minimal, `GET /api/v1/meta` protégé par Sanctum, dashboard et mobile qui lisent la santé.

**Phase 2 — faite :** schéma métier initial, inscription, connexion Flutter par jeton, connexion dashboard par cookies Sanctum, rôles, permissions, profil et consentements.

Le suivi détaillé est dans [docs/06-suivi-fonctionnalites.md](docs/06-suivi-fonctionnalites.md).

## Prérequis Windows

Poste de référence : Windows, VS Code, projets dans `D:\PROJETS`, PHP 8.5.

- Git
- PHP 8.5 avec `pdo_pgsql`, `pgsql`, `openssl`, `mbstring`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`
- Composer 2
- Node.js 22.18+ ou 24.12+ (LTS recommandé)
- Flutter SDK 3.50+ et Android Studio / SDK
- Python 3.12 ou plus récent, utile plus tard pour `analytics/`
- Docker Desktop, pour PostgreSQL + PostGIS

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
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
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
- Une donnée simulée est affichée comme simulée.
- Signalement, alerte et incident restent distincts.
- `GET /api/v1/health` reste public, minimal et limité en débit. Les routes publiques d'authentification sont limitées. Le reste de l'API exige Sanctum.
- Flutter utilise un jeton Bearer. Le dashboard utilise un cookie de session, jamais `localStorage`.
