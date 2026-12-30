# Infrastructure locale

## Rôle

Fournir PostgreSQL + PostGIS pour le développement. Les autres composants seront ajoutés ici seulement s'ils doivent tourner en conteneur.

## Contenu

- [`docker-compose.yml`](docker-compose.yml) : base PostGIS
- [`.env.example`](.env.example) : identifiants locaux d'exemple
- [`postgres/init/01-extensions.sql`](postgres/init/01-extensions.sql) : extensions PostGIS

## Démarrage

Prérequis : Docker Desktop.

```powershell
cd D:\PROJETS\YM-FTTH\infra
copy .env.example .env
docker compose up -d
docker compose ps
docker compose exec postgres pg_isready -U moov -d moov_connect
```

Arrêt :

```powershell
docker compose down
```

Le mot de passe d'exemple doit être changé dans `.env`. Le fichier `.env` n'est pas versionné.

## Phase 1

Brancher Laravel sur `127.0.0.1:5432`, base `moov_connect`, utilisateur `moov`, puis vérifier les migrations.

Cette base locale ne contient aucune donnée Moov Africa.
