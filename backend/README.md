# Backend — API Laravel

## Rôle

Monolithe modulaire Laravel. Il porte l'authentification, les utilisateurs, les sessions de test, l'enregistrement des résultats, l'orchestration du diagnostic, les signalements, les alertes, les incidents, l'API des deux interfaces et la journalisation.

Le trafic de mesure ne passe pas par ce backend. Laravel crée la session, puis reçoit les résultats.

## État

Phase 1 : Laravel 13, PHP 8.5, PostgreSQL + PostGIS, Sanctum, endpoints de socle.

- `GET /api/v1/health` : seul endpoint API public, minimal, limité en débit.
- `GET /api/v1/meta` : protégé par Sanctum.

Les modules métier existent comme dossiers, sans logique de Phase 2+.

## Lancement local

```powershell
cd D:\PROJETS\YM-FTTH\backend
copy .env.example .env
composer install
php artisan key:generate
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
```

Tests :

```powershell
php artisan test
```

Les tests utilisent PostgreSQL + PostGIS, base `moov_connect_test`.

Voir [docs/04-contrats-api.md](../docs/04-contrats-api.md).
