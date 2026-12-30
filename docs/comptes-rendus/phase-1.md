# Compte rendu — Phase 1

## 1. Objectif de la phase

Initialiser le socle technique pour que les composants communiquent : Laravel, Vue.js, Flutter, PostgreSQL + PostGIS, premières API, sans authentification complète, sans mesures réelles et sans diagnostic.

## 2. Travail effectué

- Laravel 13.50 installé dans `backend/`, PHP 8.5, driver `pgsql`, Sanctum, modules vides.
- Migration d'activation PostGIS, tables techniques Laravel et Sanctum.
- `GET /api/v1/health` public, minimal, limité en débit.
- `GET /api/v1/meta` protégé par Sanctum.
- Format de succès et d'erreur JSON, `X-Request-Id`, CORS pour le dashboard.
- Dashboard Vue.js 3 + Vite + TypeScript, page « Dashboard opérateur — socle ».
- Application Flutter Android, écran de socle, URL configurable, `10.0.2.2` par défaut.
- Docker Compose PostGIS démarré et vérifié.
- Scripts PowerShell et bash.
- Documentation, contrats, suivi, prompt de lancement et livrables Phase 0 manquants complétés.
- `analytics/` laissé au README : le dossier ne prévoit pas de squelette obligatoire en Phase 1.

## 3. Architecture ou fichiers concernés

- `backend/` : API Laravel, modules, health, meta, tests
- `web-dashboard/` : page de socle
- `mobile/` : écran de socle
- `infra/` : Compose PostGIS et base de test
- `scripts/` : démarrage local
- `docs/` : contrats, décisions validées, critères, comptes rendus

## 4. Commandes exécutées

```bash
composer create-project laravel/laravel
php artisan install:api
php artisan migrate
php artisan test
npm install
npm run test:unit -- --run
npm run build
flutter create --platforms=android
flutter pub get
flutter analyze
flutter test
docker compose up -d
curl http://127.0.0.1:8000/api/v1/health
curl http://127.0.0.1:8000/api/v1/meta
```

## 5. Tests réalisés

- PHPUnit / `php artisan test` sur PostgreSQL + PostGIS, base `moov_connect_test`
- appel HTTP réel de health, meta anonyme, meta authentifié, CORS
- Vitest et `npm run build`
- `flutter analyze` et `flutter test`
- `docker compose` : `pg_isready` et `PostGIS_Version()`
- chargement HTTP du dashboard sur `http://127.0.0.1:5173`
- parcours navigateur : titre, bandeau de simulation, état health, bouton Actualiser, absence d'erreur CORS

## 6. Résultats des tests

- backend : 11 tests, 49 assertions, tous verts
- health réel : `status=ok`, `database=ok`, `postgis=ok`, `version=0.1.0`
- meta sans jeton : `401 unauthenticated`
- meta avec jeton Sanctum de test : `200`
- dashboard : 1 test Vitest vert, build Vite vert
- Flutter : analyze sans issue, 1 widget test vert
- PostGIS Docker : healthy, version 3.7
- dashboard dans le navigateur : titre, bandeau de simulation, état `ok`, actualisation réussie, pas d'erreur CORS

Non réalisé : parcours réel dans un émulateur Android ou sur un téléphone. Le widget test Flutter utilise un client HTTP simulé de test, ce n'est pas une mesure réseau.

## 7. Problèmes rencontrés

- le checkout initial de l'agent était en retard sur `main`, corrigé par `git fetch` ;
- Docker n'était pas démarré au boot, le daemon a été lancé ensuite ;
- PostgreSQL natif occupait le port 5432, il a été arrêté pour laisser Compose publier la base du projet ;
- `GET /api/v1/meta` sans en-tête `Accept: application/json` renvoyait d'abord 500, faute de route `login`.

## 8. Solutions apportées

- fetch de `origin/main` avant de commencer ;
- démarrage manuel de Docker, arrêt de PostgreSQL natif ;
- middleware qui force JSON sur les routes API, afin qu'un appel anonyme rende `401` et non une redirection impossible.

## 9. Limites restantes

- authentification complète absente, volontairement reportée en Phase 2 ;
- schéma métier non migré ;
- serveur de mesure absent ;
- analytics Python non initialisé, conformément au cadrage Phase 1 ;
- application Flutter non exécutée sur émulateur dans cet environnement ;
- `npm audit` signale des vulnérabilités modérées dans l'arbre de développement du dashboard, sans `audit fix --force` ;
- hébergement de démonstration toujours ouvert.

## 10. Prochaine étape

Phase 2 : schéma de données utile, inscription, connexion, rôles, protection des routes et profil. Ne pas commencer tant que Martial n'a pas relu cette Phase 1.
