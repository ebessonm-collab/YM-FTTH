# Backend — API Laravel

## Rôle

Monolithe modulaire Laravel. Il porte l'authentification, les utilisateurs, les sessions de test, l'enregistrement des résultats, l'orchestration du diagnostic, les signalements, les alertes, les incidents, l'API des deux interfaces et la journalisation.

Le trafic de mesure ne passe pas par ce backend. Laravel crée la session, puis reçoit les résultats.

## État

Phase 0 : dossier réservé, variables d'exemple dans [`.env.example`](.env.example).  
Le projet Laravel n'est pas encore créé.

## Phase 1

- Créer le projet Laravel 13 dans ce dossier, compatible PHP 8.5.
- Brancher PostgreSQL + PostGIS.
- Copier `.env.example` vers `.env`, générer `APP_KEY`.
- Exposer `GET /api/v1/health`.
- Vérifier que l'API joint la base.

Commandes prévues, à exécuter en Phase 1 :

```powershell
cd D:\PROJETS\YM-FTTH\backend
php artisan serve
```

Voir [docs/02-environnements.md](../docs/02-environnements.md) et [docs/04-contrats-api.md](../docs/04-contrats-api.md).
