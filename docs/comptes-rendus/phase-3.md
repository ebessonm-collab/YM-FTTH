# Compte rendu — Phase 3

## 1. Objectif de la phase

Permettre un test réel depuis le client vers un serveur de mesure indépendant, sans faire transiter le trafic de débit par Laravel ni par Python. Laravel crée la session et le jeton temporaire, enregistre les résultats, et expose l'historique de l'abonné. Le diagnostic reste hors périmètre.

## 2. Travail effectué

- Vérification préalable : la PR #3 est fusionnée dans `main` au commit `f7696999`, après 6 vérifications CI vertes.
- Serveur Go dans `measurement/`, exécuté dans Docker, port `8085`.
- Endpoints `GET /health`, `GET /config`, `GET /ping`, `GET /download`, `POST /upload`.
- Jetons temporaires signés HMAC-SHA256, avec expiration, périmètre, limites de volume, de durée, de concurrence et de fréquence.
- Laravel : création de session, délivrance du jeton, enregistrement des résultats, historique isolé par abonné, administration minimale des serveurs.
- Flutter : lancement d'un test réel, calcul honnête des indicateurs, affichage de l'historique.
- Perte de paquets déclarée non disponible, car HTTP/TCP ne permet pas de l'établir.
- Documentation WSL2 / Docker Compose, CI GitHub avec un job Go.

## 3. Architecture ou fichiers concernés

- `measurement/` : serveur Go, Dockerfile, Docker Compose, tests
- `backend/` : module Measurement, jetons, sessions, résultats, historique
- `mobile/` : client de mesure et historique
- `docs/04`, `docs/05`, `docs/06`, README
- `.github/workflows/phase1-socle.yml` : job Go ajouté

Le serveur Go ne se connecte pas à PostgreSQL.

## 4. Commandes exécutées

```bash
git fetch origin main
go test ./...
php artisan migrate --seed
php artisan test
flutter analyze
flutter test
docker compose up -d --build
curl http://127.0.0.1:8085/health
bash scripts/e2e-measurement.sh
```

Sous Windows, Martial utilisera WSL2 Ubuntu et Docker Compose, avec les commandes du README.

## 5. Tests réalisés

- `go test ./...` : jetons valides, invalides et expirés, transferts montants et descendants, limites de volume, de concurrence et de fréquence
- `php artisan test` : création de session, jeton, résultats, historique isolé, refus d'une perte de paquets inventée
- conteneur Docker réellement démarré, `GET /health` réel
- mesure locale de bout en bout : Laravel → jeton → Go → résultats → Laravel
- `flutter analyze` et `flutter test`
- dashboard : Vitest et `npm run build`

## 6. Résultats des tests

- Go : tous les tests verts
- backend : 35 tests, 165 assertions, tous verts
- health Go réel : `status=ok`, `protocol=http-tcp`, `version=0.3.0`
- ping Go sans jeton : `401`
- ping Go avec jeton invalide : `401` `measurement_token_invalid`
- e2e local : session `completed`, `is_simulated=false`, perte de paquets `non disponible`, historique `total=1`
- Flutter : analyze sans issue, 3 tests verts
- dashboard : 2 tests Vitest verts, build Vite vert

Les débits e2e observés sur la boucle locale de l'agent sont ceux de cette machine, pas une mesure Moov Africa ni un résultat de téléphone.

Non réalisé : parcours réel dans un émulateur Android ou sur un téléphone. L'environnement d'agent n'a ni `/dev/kvm` ni appareil Android.

## 7. Problèmes rencontrés

- le checkout initial de l'agent était en retard sur `main` ;
- PHP, Composer, Docker et Flutter n'étaient pas préinstallés ;
- `optional($date)?->utc()` provoquait une erreur 500 à la création de session ;
- le jitter Flutter était d'abord calculé après tri des RTT, ce qui cassait l'ordre des échantillons.

## 8. Solutions apportées

- fetch de `origin/main` et confirmation de la fusion de la PR #3 ;
- installation de PHP 8.5, Composer, Docker et Flutter 3.50.4 ;
- formatage des dates nullables sans `optional()` ;
- calcul du jitter sur les RTT dans l'ordre d'observation, puis médiane sur une copie triée.

## 9. Limites restantes

- test sur émulateur Android ou téléphone physique à faire par Martial ;
- perte de paquets non disponible avec le protocole HTTP/TCP actuel ;
- jitter limité à la variation des RTT HTTP ;
- informations Wi-Fi non collectées en Phase 3 (`available=false`, SSID non collecté) ;
- diagnostic non commencé, conformément à la Phase 3 ;
- URL publique du serveur de mesure à adapter pour l'émulateur et le téléphone ;
- hébergement de démonstration toujours ouvert.

## 10. Prochaine étape

Phase 4 : moteur de diagnostic explicable. Ne pas commencer tant que Martial n'a pas relu cette Phase 3 et validé les critères d'acceptation.
