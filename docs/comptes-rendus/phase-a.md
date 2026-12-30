# Compte rendu — Phase A

## 1. Objectif

Clore la Phase 6 en rendant immuable la nature simulée ou réelle d'un épisode d'alerte, sans créer d'incident et sans activer le planificateur.

## 2. Travail réalisé

- `refreshEpisode()` ne réécrit plus `is_simulated` ni `simulation_label`.
- Le moteur `6.1.0` évalue séparément les données réelles et simulées.
- Une fenêtre mixte ne clôture pas un épisode tant que celui-ci conserve des données de sa propre nature.
- `source_changed` ne s'applique que si l'épisode n'a plus aucune donnée admissible de sa nature et que l'autre nature est admissible.
- Si cette autre nature est sous le seuil, aucun nouvel épisode n'est ouvert.
- Ce n'est pas une disparition : `disparue` reste réservé à deux évaluations négatives.
- L'événement append-only `episode_ended` porte le motif `source_changed`. `AuditLogger` enregistre `alert.episode_ended`.
- Un nouvel épisode `a_qualifier` n'est ouvert que si l'autre périmètre satisfait indépendamment les seuils.
- La qualification humaine de l'ancien épisode reste sur cet épisode et ne se transmet jamais.
- Une évaluation vide (`sample_size=0`) n'est pas traitée comme un changement de nature, afin de conserver la disparition d'un épisode simulé.
- `CORRELATION_SCHEDULER_ENABLED=false` reste la valeur par défaut.
- Le dashboard affiche « Changement de nature des données » pour `source_changed`.

## 3. Fichiers

- `backend/app/Modules/Correlation/AlertEpisodeService.php`
- `backend/app/Modules/Correlation/README.md`
- `backend/tests/Feature/AlertEpisodeSourceSeparationTest.php`
- `backend/tests/Feature/AlertCorrelationConcurrencyTest.php`
- `web-dashboard/src/alerts/labels.ts`
- `web-dashboard/src/__tests__/Alerts.spec.ts`
- `README.md`
- `docs/06-suivi-fonctionnalites.md`
- `docs/10-plan-et-criteres-acceptation.md`
- `docs/14-moteur-correlation-phase-6.md`
- `docs/15-audit-global-et-plan-de-finalisation.md`
- `docs/README.md`
- `docs/comptes-rendus/phase-a.md`

## 4. Commandes

```bash
cd backend && DB_DATABASE=moov_connect_test php artisan migrate:fresh --force
cd backend && php artisan test
cd measurement && go test ./... -count=1
cd mobile && flutter analyze && flutter test
cd web-dashboard && npm run test:unit -- --run
cd web-dashboard && npm run build
```

## 5. Tests

- simulé → réel : ancien épisode clos, nouveau réel `a_qualifier` ;
- réel → simulé : même règle en sens inverse ;
- épisode confirmé ou rejeté : nature inchangée, qualification non transmise ;
- non-mélange des observations ;
- idempotence du rejeu d'un changement de nature ;
- concurrence de deux jobs pendant un changement de nature ;
- persistance consécutive et disparition après deux évaluations négatives ;
- planificateur désactivé par défaut ;
- `incidents` et `incident_reports` vides.

## 6. Résultats

- `php artisan test` : 209 tests, 1079 assertions, tous verts
- `go test ./... -count=1` : 18 tests verts
- `flutter analyze` : aucun problème
- `flutter test` : 7 tests verts
- Vitest : 27 tests verts
- `npm run build` : vert

## 7. Problèmes

Une évaluation sans donnée pose `is_simulated=false` dans le moteur, même après un épisode simulé. Comparer seulement ce booléen aurait transformé une disparition simulée en faux changement de nature.

## 8. Solutions

Le changement de nature n'est reconnu que si l'évaluation contient des données homogènes d'une autre nature, ou un mélange. Une évaluation vide continue le chemin de disparition.

## 9. Limites

- Zone de profil toujours déclarative.
- Seuils toujours expérimentaux.
- Planificateur toujours désactivé. Aucune alerte réelle n'est activée.
- Pas d'incident, pas de Phase B.
- Pas d'essai Android réel ni de campagne navigateur complète dans cette phase.
- Le payload d'événement `source_changed` n'est pas exposé par l'API ; le dashboard lit `observation_state`.

## 10. Prochaine étape

Attendre la revue de Martial. Ne pas fusionner. Ne pas commencer la Phase B.
