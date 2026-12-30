# Compte rendu — Phase 6 PR B

## 1. Objectif

Implémenter le moteur déterministe de corrélation collective, sans job, sans écriture d'alerte, sans route et sans incident.

## 2. Travail effectué

- Service `CorrelationEngine` isolé : collecte, qualification, agrégation, calcul, résultat.
- Résultat explicite `ZoneEvaluationResult`.
- Paramètres lus dans `correlation_settings`.
- Fenêtre UTC inclusive `[T − 15 min, T]`.
- Déduplication des abonnés.
- Exclusion des serveurs `unknown`, `unavailable`, `degraded`.
- Exclusion Wi-Fi seul et catégorie `autre` comme anomalie d'accès.
- Correction minimale de provenance : `test_sessions.zone_source`.
- Documentation `docs/14-moteur-correlation-phase-6.md`.

## 3. Fichiers concernés

Voir la PR.

## 4. Commandes

```bash
php artisan test
go test ./...
flutter analyze
flutter test
npm run test:unit -- --run
npm run build
```

## 5. Tests

Les 20 scénarios demandés, plus diagnostic inconclusif, déterminisme, provenance de zone, absence d'effet de bord.

## 6. Résultats

- `php artisan test` : 152 tests, 785 assertions, tous verts.
- `go test ./...` : vert.
- `flutter analyze` : aucun problème.
- `flutter test` : 7 tests verts.
- dashboard : 3 tests Vitest verts, build vert.

## 7. Problèmes

La zone d'une session pouvait venir du client, y compris à l'enregistrement des résultats. Une zone non nulle n'était donc pas une preuve de fiabilité.

## 8. Solutions

Enregistrement de `zone_source`. Seule une zone copiée du profil serveur est fiable pour une session. Un signalement n'est fiable que s'il est affecté par un opérateur, hérité d'une session fiable, ou aligné sur le profil sans session.

## 9. Limites

Pas d'alertes, pas de job, pas d'épisodes persistés. La zone de profil reste déclarative. Les sessions historiques sans `zone_source` sont exclues.

## 10. Prochaine étape

Attendre la validation de Martial. Ne pas fusionner. Ne pas commencer la PR C.
