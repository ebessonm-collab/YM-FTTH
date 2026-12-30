# Moov Connect AI

Plateforme de diagnostic, de suivi et d'aide à l'analyse de l'expérience de connexion des abonnés fibre.

- **Produit :** Moov Connect AI
- **Dépôt :** [ebessonm-collab/YM-FTTH](https://github.com/ebessonm-collab/YM-FTTH)
- **Contexte :** Concours Moov Application 2027 — Moov Africa Côte d'Ivoire
- **État :** Phase 0 terminée (cadrage et initialisation). Aucune application n'est encore générée.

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
├── backend/            API Laravel — Phase 1
├── mobile/             Application Flutter — Phase 1
├── web-dashboard/      Dashboard Vue.js — Phase 1
├── analytics/          Moteur Python — phases d'analyse
├── measurement/        Serveur de mesure — Phase 3
├── infra/              Docker Compose PostgreSQL + PostGIS
├── data/               Jeux de démonstration simulés
├── docs/               Documentation
├── scripts/            Scripts d'aide
├── .editorconfig
├── .gitignore
└── README.md
```

Chaque dossier de composant contient un README qui décrit son rôle et le travail prévu en Phase 1.

## Documentation

| Document | Contenu |
| --- | --- |
| [docs/00-dossier-de-lancement.md](docs/00-dossier-de-lancement.md) | Dossier de lancement source |
| [docs/01-architecture.md](docs/01-architecture.md) | Architecture cible |
| [docs/02-environnements.md](docs/02-environnements.md) | Environnements et variables |
| [docs/03-conventions.md](docs/03-conventions.md) | Conventions de travail |
| [docs/04-contrats-api.md](docs/04-contrats-api.md) | Contrats API initiaux |
| [docs/05-ambiguites-et-risques.md](docs/05-ambiguites-et-risques.md) | Ambiguïtés, risques, décisions ouvertes |
| [docs/06-suivi-fonctionnalites.md](docs/06-suivi-fonctionnalites.md) | Suivi par phase |

## État d'avancement

**Phase 0 — faite :** dépôt, arborescence, documentation de cadrage, conventions, contrats initiaux, Docker Compose de base.

**Phase 1 — non commencée :** installer Laravel, Flutter et Vue.js, brancher PostgreSQL + PostGIS, premières API, faire communiquer les composants.

Le suivi détaillé est dans [docs/06-suivi-fonctionnalites.md](docs/06-suivi-fonctionnalites.md).

## Prérequis prévus pour la Phase 1

Poste de référence : Windows, VS Code, projets dans `D:\PROJETS`, PHP 8.5.

- Git
- PHP 8.5 avec `pdo_pgsql` et `pgsql`
- Composer 2
- Node.js LTS
- Flutter SDK et Android SDK
- Python 3.12 ou plus récent
- Docker Desktop, recommandé pour PostgreSQL + PostGIS

Laravel 13 est le choix proposé, compatible avec PHP 8.5.

## Commandes prévues

### Cloner le dépôt

```powershell
cd D:\PROJETS
git clone https://github.com/ebessonm-collab/YM-FTTH.git
cd YM-FTTH
```

### Préparer la base, déjà possible

```powershell
cd D:\PROJETS\YM-FTTH\infra
copy .env.example .env
docker compose up -d
docker compose ps
```

### Phase 1, après validation du cadrage

Les commandes exactes seront exécutées et vérifiées pendant la Phase 1. Intention :

```powershell
# API
cd D:\PROJETS\YM-FTTH\backend
# création du projet Laravel 13, puis :
copy .env.example .env
php artisan key:generate
php artisan serve

# Dashboard
cd D:\PROJETS\YM-FTTH\web-dashboard
# création du projet Vue.js, puis :
npm install
npm run dev

# Mobile
cd D:\PROJETS\YM-FTTH\mobile
# création du projet Flutter, puis :
flutter pub get
flutter run
```

Ces commandes de frameworks ne fonctionnent pas encore : les projets ne sont pas générés.

## Règles de démonstration

- Un test depuis le téléphone n'est pas une mesure officielle de Moov.
- Une hypothèse n'est pas une panne confirmée.
- Une donnée simulée est affichée comme simulée.
- Signalement, alerte et incident restent distincts.
