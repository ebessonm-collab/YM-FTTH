# Dashboard web — Vue.js

## Rôle

Interface des équipes : vue générale, alertes, cartographie, incidents et analyses. Elle consomme uniquement l'API Laravel.

## État

Phase 4 : Vue.js 3, cookies Sanctum, consultation en lecture seule d'un diagnostic par identifiant de session, selon les rôles autorisés. Les écrans métier complets restent en Phase 7.

## Lancement local

```powershell
cd D:\PROJETS\YM-FTTH\web-dashboard
copy .env.example .env
npm install
npm run dev
```

URL locale : `http://127.0.0.1:5173`.

Construction :

```powershell
npm run build
```
