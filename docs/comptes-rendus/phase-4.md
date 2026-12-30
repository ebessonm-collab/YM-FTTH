# Compte rendu — Phase 4

## 1. Objectif de la phase

Implémenter le moteur de diagnostic déterministe dans Laravel, module `Diagnosis`, conformément à `docs/11` et à la relecture de Martial sur la PR #6. Aucun modèle ML ni service Python. La Phase 5 n'est pas commencée.

## 2. Travail effectué

- Moteur R1 à R10, formule de confiance, versions et justificatifs, validés par Martial.
- Serveur `degraded` validé : hypothèses réseau limitées, jamais conclusion.
- `POST /tests/{id}/feedback` et liste opérateur des tests reportés à la Phase 5, validé.
- Corrections demandées avant fusion :
  - R7 : malus `-0.08` seulement si les trois diagnostics précédents sont valides, concluants, même appareil, même serveur, moins de 24 heures ;
  - état serveur fondé sur `measurement_server_status` produit par Go pendant la mesure ; jamais `unavailable` à cause d'un seul transfert nul ; absent ou ambigu → `unknown` ;
  - Laravel ne réinterroge pas Go au diagnostic ;
  - isolation géographique : analyste, superviseur et support limités à leur zone ; seul `diagnosis.read.all` voit toutes les zones ;
  - `updateSettings()` : validation numérique, bornes min/max, cohérence des seuils.
- Addendum daté ajouté dans `docs/11` pour ces décisions validées.
- `ruleset_version=2026-12-30-r3`.

## 3. Architecture ou fichiers concernés

- `backend/app/Modules/Diagnosis/`
- `measurement/` : `measurement_server_status` explicite
- Flutter : transmission de l'état Go
- `DiagnosisController::visibleSession()`
- `docs/04`, `docs/05`, `docs/06`, `docs/11` addendum, ce compte rendu

## 4. Commandes exécutées

```bash
php artisan migrate --seed
php artisan test
go test ./...
flutter analyze
flutter test
npm run test:unit -- --run
npm run build
bash scripts/e2e-measurement.sh
```

## 5. Tests réalisés

- S1 à S15, F34/F35/F36, règles R1 à R10
- R7 : malus seulement si historique éligible
- état `unknown` et transfert nul sans `unavailable`
- accès : abonné, autre abonné `404`, opérateur zone A → session zone B `404`, administrateur autorisé
- seuils : négatifs, excessifs, non numériques, incohérents
- Go : statut explicite sur health, config, ping, download, upload
- Flutter : transmission de `measurement_server_status`
- dashboard Vitest et build
- e2e local

## 6. Résultats des tests

- backend : 95 tests, 493 assertions, verts, PostgreSQL + PostGIS
- Go : tests verts, `measurement_server_status=ok` exposé
- Flutter : analyze sans issue, 6 tests verts
- dashboard : 3 tests Vitest verts, build vert
- e2e local : session `completed`, statut serveur Go `ok`, diagnostic `connexion_satisfaisante` à `0.45`, `ruleset_version=2026-12-30-r3`, perte `non disponible`

Les débits e2e sont ceux de cette machine, pas une mesure Moov Africa.

## 7. Problèmes rencontrés

- l'état serveur était auparavant déduit d'un transfert nul ou d'un défaut `ok` ;
- `DIAGNOSIS_READ_ANY` ouvrait toutes les zones ;
- les seuils acceptaient des valeurs non contrôlées ;
- le malus R7 n'exigeait pas appareil, serveur, conclusion et fenêtre de 24 heures.

## 8. Solutions apportées

- statut explicite Go enregistré avec la session ;
- permissions `diagnosis.read.zone` et `diagnosis.read.all` ;
- validateur de seuils ;
- historique filtré selon le critère validé.

## 9. Limites restantes

- test téléphone / émulateur à faire par Martial ;
- feedback et liste opérateur en Phase 5 ;
- un diagnostic historique sans `device_id` n'entre pas dans le malus R7.

## 10. Prochaine étape

Attendre les 8 vérifications GitHub de la PR #6. Ne pas commencer la Phase 5. La fusion n'est faite que si Martial la demande après CI verte.

## Décisions finales de Martial

1. Serveur `degraded` : validé.
2. Feedback reporté à la Phase 5 : validé.
3. Liste opérateur reportée à la Phase 5 : validé.
4. R7 : critère strict validé.
5. État serveur explicite Go, `unknown` si ambigu, pas de réinterrogation : validé.
6. Isolation géographique des diagnostics : exigée.
7. Validation stricte des seuils : exigée.
