# Backend — API Laravel

## Rôle

Monolithe modulaire Laravel. Il porte l'authentification, les utilisateurs, les sessions de test, l'enregistrement des résultats, l'orchestration du diagnostic, les signalements, les alertes, les incidents, l'API des deux interfaces et la journalisation.

Le trafic de mesure ne passe pas par ce backend. Laravel crée la session, puis reçoit les résultats.

## État

Préparation Phase 4 : authentification Sanctum, sessions de test, jetons de mesure, historique, variation du temps de réponse HTTP, mesures Wi-Fi facultatives. Le diagnostic n'est pas encore implémenté.

- Flutter : jetons Bearer.
- Dashboard : cookies de session, CSRF, CORS avec credentials.
- `GET /api/v1/health` : public, minimal, limité en débit.
- Routes métier : Sanctum, compte actif, e-mail vérifié selon la route.

## Lancement local

```powershell
cd D:\PROJETS\YM-FTTH\backend
copy .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8000
```

Tests :

```powershell
php artisan test
```

Les tests utilisent PostgreSQL + PostGIS, base `moov_connect_test`.

Voir [docs/04-contrats-api.md](../docs/04-contrats-api.md).
