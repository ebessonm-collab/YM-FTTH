# Compte rendu — Phase 2

## 1. Objectif de la phase

Mettre en place l'authentification, les utilisateurs, les rôles et permissions, ainsi que le modèle de données métier initial. Flutter s'authentifie par jetons Bearer Sanctum. Le dashboard Vue.js s'authentifie par cookies de session Sanctum. Les mesures réseau et le moteur de diagnostic restent hors périmètre.

## 2. Travail effectué

- Vérification préalable : la PR #2 est fusionnée dans `main` au commit `a4603e70`.
- Migrations métier initiales : identité, rôles, permissions, profils, consentements, appareils, zones PostGIS, audit, et tables des phases suivantes sans API de mesure ni de diagnostic.
- Inscription, connexion, déconnexion, `GET /auth/me`, reset de mot de passe, vérification d'e-mail, liste et révocation des sessions.
- Flutter : jetons Bearer, stockage sécurisé.
- Dashboard : cookies Sanctum, CSRF, CORS avec credentials, aucun jeton dans `localStorage`.
- Cinq rôles : abonné, agent support, analyste, superviseur, administrateur.
- Permissions strictes, isolation des signalements et des incidents publiés par zone.
- Comptes et zones de démonstration fictifs, marqués simulés.
- Contrats API mis à jour avec les cinq précisions de Martial.

## 3. Architecture ou fichiers concernés

- `backend/` : modules Identity, Access, Profile, Admin, Audit
- `web-dashboard/` : connexion cookie, garde de route
- `mobile/` : connexion par jeton
- `docs/04`, `docs/05`, `docs/06`, `docs/09`, README
- `infra/` : PostgreSQL + PostGIS inchangé

## 4. Commandes exécutées

```bash
git fetch origin main
php artisan migrate:fresh --seed
php artisan test
npm run test:unit -- --run
npm run build
flutter analyze
flutter test
curl http://127.0.0.1:8000/api/v1/health
curl http://127.0.0.1:8000/sanctum/csrf-cookie
```

Sous Windows, Martial utilisera les équivalents PowerShell du README, avec `php artisan migrate --seed`.

## 5. Tests réalisés

- `php artisan test` sur PostgreSQL + PostGIS, base `moov_connect_test`
- appels HTTP réels : health, CSRF cookie, login dashboard avec et sans CSRF, `GET /auth/me` par cookie, refus d'un abonné sur le dashboard, login Flutter par jeton
- Vitest et `npm run build`
- `flutter analyze` et `flutter test`, y compris le flux d'auth avec client HTTP simulé
- parcours navigateur : redirection anonyme, connexion admin par cookies, absence de jeton dans `localStorage`, déconnexion, refus du compte abonné

## 6. Résultats des tests

- backend : 24 tests, 113 assertions, tous verts
- health réel : `status=ok`, `database=ok`, `postgis=ok`, `version=0.2.0`
- login dashboard sans CSRF : `419`
- login dashboard admin avec CSRF : `200`, `auth_mode=cookie`, aucun jeton renvoyé
- `GET /auth/me` avec cookie de session : `200`
- login dashboard d'un abonné : `403`
- login mobile abonné : `auth_mode=token`
- cookie de session : `HttpOnly`, `SameSite=Lax`
- dashboard : 2 tests Vitest verts, build Vite vert
- navigateur : connexion cookie réussie, `localStorage` sans jeton de session
- Flutter : analyze sans issue, 2 tests verts

Non réalisé : parcours réel dans un émulateur Android ou sur un téléphone. Les tests Flutter utilisent un client HTTP simulé, ce n'est pas une mesure réseau.

## 7. Problèmes rencontrés

- le checkout initial de l'agent était en retard sur `main` ;
- PHP, Composer, Docker et Flutter n'étaient pas préinstallés dans l'environnement d'agent ;
- après logout mobile, `GET /auth/me` restait authentifié dans le même test PHPUnit tant que le garde web n'était pas oublié ;
- une erreur CSRF 419 renvoyait d'abord le format Laravel au lieu du format API.

## 8. Solutions apportées

- fetch de `origin/main` et confirmation de la fusion de la PR #2 ;
- installation de PHP 8.5.14, Composer 2.11.4, Docker et Flutter 3.50.4 dans l'environnement d'agent ;
- révocation explicite du jeton Bearer et oubli du garde web à la déconnexion ;
- erreur CSRF rendue au format `{ error: { code: csrf_mismatch } }`.

## 9. Limites restantes

- mesures réseau et diagnostic non commencés, conformément à la Phase 2 ;
- création complète des signalements reportée en Phase 5 ; seules la lecture isolée et les politiques sont en place ;
- application Flutter non exécutée sur émulateur dans cet environnement ;
- cookies `Secure` non exigés en local HTTP ; ils le seront en production HTTPS ;
- canal mail de production non choisi ; le local journalise les messages ;
- `npm audit` signale encore des vulnérabilités modérées de développement du dashboard ;
- technologie du serveur de mesure toujours à valider avant la Phase 3.

## 10. Prochaine étape

Phase 3 : serveur de mesure, sessions de test, collecte réelle, enregistrement des résultats et historique abonné. Ne pas commencer tant que Martial n'a pas relu cette Phase 2 et tranché la technologie du serveur de mesure.
