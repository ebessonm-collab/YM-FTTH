# Compte rendu — Phase 6 PR B

## 1. Objectif

Implémenter le moteur déterministe de corrélation collective, sans job, sans écriture d'alerte, sans route et sans incident. Puis corriger la provenance de zone, l'immutabilité de session et l'admissibilité des signalements.

## 2. Travail effectué

- Service `CorrelationEngine` isolé : collecte, qualification, agrégation, calcul, résultat.
- Résultat explicite `ZoneEvaluationResult`.
- Paramètres lus dans `correlation_settings`.
- Fenêtre UTC inclusive `[T − 15 min, T]`.
- Déduplication des abonnés.
- Exclusion des serveurs `unknown`, `unavailable`, `degraded`.
- Colonne `test_sessions.zone_source` : `profile`, `client`, `none`.
- `storeResults()` ne modifie plus la zone initiale ; `zone_id` y est ignoré.
- Signalements `wifi` et `autre` exclus de `sample_size`, `distinct_subscribers` et `abnormal_ratio`.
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

Scénarios de corrélation, provenance de zone, immutabilité après `storeResults()`, exclusion Wi-Fi / `autre`, texte libre, absence d'effet de bord.

## 6. Résultats

- `php artisan test` : 166 tests, 841 assertions, tous verts.
- `go test ./...` : vert.
- `flutter analyze` : aucun problème.
- `flutter test` : 7 tests verts.
- dashboard : 3 tests Vitest verts, build vert.

## 7. Problèmes

- `storeResults()` pouvait encore remplacer la zone initiale.
- Les signalements Wi-Fi et `autre` entraient encore dans `sample_size`.
- `profile` pouvait être lu comme une localisation certifiée.

## 8. Solutions

Zone figée à la création. `zone_id` ignoré à la réception des résultats. `profile` documenté comme zone déclarative copiée par le serveur. Sessions historiques sans provenance toujours exclues. Catégories `wifi` et `autre` exclues du calcul. `qualified_category` opérateur conservée. Texte libre jamais lu.

## 9. Limites

Pas d'alertes, pas de job, pas d'épisodes persistés. La zone de profil reste déclarative. Les sessions historiques sans `zone_source` sont exclues.

## 10. Prochaine étape

Attendre la validation de Martial. Ne pas fusionner. Ne pas commencer la PR C.
