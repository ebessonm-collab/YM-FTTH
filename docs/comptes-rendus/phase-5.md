# Compte rendu — Phase 5

## 1. Objectif de la phase

Implémenter le cycle de vie des signalements conformément à `docs/12-conception-signalements.md`, validé par Martial : création, qualification, suivi, historique, statuts, feedback diagnostic et liste opérateur des tests. La Phase 6 n'est pas commencée.

## 2. Travail effectué

- Module Laravel `Reports` : création manuelle ou depuis un diagnostic, machine à états, qualification, réouverture unique sous 7 jours.
- Anti-doublon PostgreSQL par index unique partiel, `23505` traduit en `409`.
- Historique `report_events` append-only : modèle, trigger `BEFORE UPDATE OR DELETE`, transaction et `SELECT ... FOR UPDATE`.
- Zone manquante : `zone_assignment=non_affecte`, jamais de zone arbitraire, file réservée à `reports.read.all`.
- Pièces jointes API : 5 Mo par fichier, 3 maximum, MIME réel, magic bytes, nom UUID, disque privé, téléchargement authentifié.
- Correction de relecture : limite de 3 fichiers garantie sous verrou `FOR UPDATE`, `422` en cas de dépassement concurrent, vérification de `Storage::put()`, suppression du fichier physique si l'écriture ou la transaction échoue.
- `POST /tests/{id}/feedback` unique et non modifiable, sans réentraînement.
- Liste opérateur des tests isolée par zone, sans nom ni e-mail.
- Notifications in-app uniquement.
- Flutter : création, suivi, historique, réouverture, feedback, notifications. Le sélecteur de pièces jointes est différé à la Phase 8 et n'est pas présenté comme disponible.
- Dashboard Vue : file de zone, file des non affectés, qualification, liste des tests, cookies Sanctum.

## 3. Architecture ou fichiers concernés

- `backend/app/Modules/Reports/ReportService.php`
- migrations Phase 5, permissions `reports.read.zone` / `reports.read.all`
- `mobile/lib/reports_api.dart`, `mobile/lib/reports_panel.dart`
- `web-dashboard/src/api/reports.ts`, `web-dashboard/src/views/HomeView.vue`
- `docs/04`, `docs/05`, `docs/06`, `docs/12`, README, ce compte rendu

## 4. Commandes exécutées

```bash
php artisan test
go test ./...
flutter analyze
flutter test
npm run test:unit -- --run
npm run build
```

## 5. Tests réalisés

- Feature Laravel des signalements, isolation, pièces jointes, feedback, append-only, rollback, concurrence PostgreSQL.
- Téléversements simultanés autour de la limite de 3 fichiers.
- Échec de `put()` sans enregistrement.
- Échec SQL après écriture avec suppression du fichier physique.
- Suite Laravel complète sur PostgreSQL + PostGIS.
- Tests Go, Flutter et dashboard.

## 6. Résultats des tests

- `php artisan test` : 118 tests, 610 assertions, tous verts.
- `go test ./...` : vert.
- `flutter analyze` : aucun problème.
- `flutter test` : 7 tests verts.
- dashboard : 3 tests Vitest verts, build vert.

## 7. Problèmes rencontrés

- une violation d'unicité PostgreSQL abortait la transaction de test si elle n'était pas encapsulée dans un savepoint ;
- le trigger append-only abortait aussi la transaction suivante du même test ;
- `reports.read.any` ouvrait tous les signalements sans filtre de zone ;
- un dépassement concurrent de la limite de 3 pièces jointes pouvait lever une exception non interceptée ;
- un fichier pouvait rester sur disque si la transaction SQL échouait après l'écriture.

## 8. Solutions apportées

- création, feedback et réouverture dans une transaction ;
- tests UPDATE et DELETE SQL séparés, chacun dans sa propre transaction ;
- remplacement de `reports.read.any` par `reports.read.zone` et `reports.read.all` ;
- verrou `SELECT ... FOR UPDATE` avant le comptage des pièces jointes, `422` si la limite est atteinte ;
- vérification du résultat de `put()` avant l'insertion ;
- suppression compensatoire du fichier si l'écriture ou la transaction échoue.

## 9. Limites restantes

- le sélecteur de pièces jointes Flutter est explicitement différé à la Phase 8 ; le téléversement n'est pas disponible sur mobile ;
- test téléphone réel et parcours navigateur à faire lors de la campagne globale ;
- conservation RGPD de l'historique à valider avant la Phase 9 ;
- Phase 6 non commencée.

## 10. Prochaine étape

Faire relire la correction de la PR #8. Ne pas fusionner dans cette étape. Ne pas commencer la Phase 6.
