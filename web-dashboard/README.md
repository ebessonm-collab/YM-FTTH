# Dashboard web — Vue.js

## Rôle

Interface des équipes : vue générale, alertes, cartographie, incidents et analyses. Elle consomme uniquement l'API Laravel.

## État

Phase 1 : Vue.js 3, Vite et TypeScript. La page d'accueil « Dashboard opérateur — socle » appelle `GET /api/v1/health` et affiche clairement « données de démonstration / simulation ».

Les écrans métier arrivent surtout en Phase 7.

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
