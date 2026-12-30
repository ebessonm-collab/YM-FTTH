# Compte rendu — Phase 6 PR A

## 1. Objectif

Préparer les structures techniques de la corrélation collective, sans moteur, sans job, sans génération d'alerte et sans Phase 7.

## 2. Travail effectué

- Modèles `Alert`, `AlertEvidence`, `AlertComment`, `AlertObservation`, `CorrelationSetting`.
- Table `correlation_settings` distincte de `diagnosis_settings`.
- Colonnes d'épisode sur `alerts`, table `alert_observations`.
- Index temporels et index unique partiel des épisodes actifs.
- Permissions : analyste en lecture seule ; support et superviseur peuvent qualifier.
- `CorrelationSettingsSeeder` : insertion uniquement si la clé est absente. Une valeur personnalisée n'est jamais écrasée.

## 3. Fichiers concernés

Voir la PR. Documentation : `docs/13-fondations-correlation-phase-6.md`.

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

Fondations de corrélation, permissions, isolation de zone, non-régression Phase 5.

## 6. Résultats

- `php artisan test` : 127 tests, 677 assertions, tous verts.
- `go test ./...` : vert.
- `flutter analyze` : aucun problème.
- `flutter test` : 7 tests verts.
- dashboard : 3 tests Vitest verts, build vert.
- migration PostgreSQL vérifiée sur une base jetable.

## 7. Problèmes

L'analyste avait `alerts.confirm` et `alerts.reject`. Support n'avait aucune permission d'alerte. Superviseur n'avait que la lecture.

## 8. Solutions

Synchronisation via `PermissionCatalog` et `RolePermissionSeeder`. Tables existantes conservées.

## 9. Limites

Détection non activée. Pas de route ni d'écran d'alerte. PR B non commencée.

## 10. Prochaine étape

Attendre la validation de Martial. Ne pas fusionner. Ne pas commencer la PR B.
