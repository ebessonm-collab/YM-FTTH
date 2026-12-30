# Dashboard web — Vue.js

## Rôle

Interface des équipes : vue générale, alertes, cartographie, incidents et analyses. Elle consomme uniquement l'API Laravel.

## État

Phase 6 PR D : Vue.js 3, cookies Sanctum, file des signalements de zone, liste et détail des alertes candidates, qualification selon le rôle. Pas de carte. Les écrans métier complets restent en Phase 7.

Une alerte simulée affiche « Simulation — données fictives » sur sa propre ligne. La liste n'utilise pas de bandeau global de simulation. La zone affichée est déclarée dans le profil : ce n'est pas une localisation physique vérifiée. Une alerte est un signal à qualifier, pas un incident confirmé. Les dates sont affichées en heure d'Abidjan (UTC). `sample_size` correspond aux abonnés évalués ; `distinct_subscribers` aux abonnés en anomalie.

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
