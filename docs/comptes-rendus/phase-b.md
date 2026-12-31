# Compte rendu — Phase B

## 1. Objectif

Implémenter le cycle de vie des incidents, séparé des alertes, sans création automatique.

## 2. Travail réalisé

- Transformation d'une alerte confirmée par le superviseur ou l'administrateur.
- Création manuelle, attribution, commentaires, transitions, publication, clôture.
- `incidents.create.from_alert` retiré à l'analyste.
- Incident simulé publiable seulement dans une zone de démonstration, avec le libellé `Simulation — données fictives`.
- Historique `incident_events` append-only et `AuditLogger`.
- Attribution limitée à un opérateur actif de la zone de l'incident.
- Migration de données pour aligner les permissions d'une base déjà peuplée.
- Écran dashboard reporté en Phase D. Flutter non modifié.

## 3. Fichiers

- migration `2026_12_31_100000_phase_b_incident_lifecycle.php`
- migration `2026_12_31_110000_phase_b_incident_permissions.php`
- permissions, policy, service, contrôleur, routes
- tests `IncidentApiTest`, `IncidentConcurrencyTest`, `IncidentMigrationRollbackTest`, `IncidentPermissionMigrationTest`
- `docs/04`, `docs/06`, `docs/15`, `docs/16`, `README.md`

## 4. Commandes

```bash
cd backend && DB_DATABASE=moov_connect_test php artisan migrate:fresh --force
cd backend && php artisan test
cd measurement && go test ./... -count=1
cd mobile && flutter analyze && flutter test
cd web-dashboard && npm run test:unit -- --run
cd web-dashboard && npm run build
```

Mise à jour d'une base existante, sans `migrate:fresh` :

```bash
cd backend
php artisan migrate --force
```

## 5. Tests

Permissions par rôle, isolation, transitions, alerte non confirmée, double transformation, concurrence, simulé/réel, refus de publication en zone réelle, dépublication à la clôture, rattachement des signalements, lecture publiée, aucune création automatique, rollback de migration, attribution, trigger SQL append-only, migration des permissions sur l'ancien catalogue, idempotence.

## 6. Résultats

- `php artisan test` : 235 tests, 1230 assertions, tous verts
- `go test ./... -count=1` : 18 tests verts
- `flutter analyze` : aucun problème
- `flutter test` : 7 tests verts
- Vitest : 27 tests verts
- `npm run build` : vert

## 7. Problèmes

Le catalogue donnait encore la transformation à l'analyste. Le libellé public des incidents publiés n'était pas celui des alertes. L'attribution acceptait n'importe quel utilisateur existant. `migrate` seul ne mettait pas à jour les rôles d'une base déjà peuplée.

## 8. Solutions

Permissions réalignées sur les décisions validées, y compris par migration de données. Libellé public aligné sur `Simulation — données fictives`. Publication simulée limitée aux zones de démonstration. Attribution refusée pour un abonné, un compte inactif ou un opérateur hors zone.

`down()` de la migration de permissions restaure l'état antérieur des autres rôles et permissions, puis supprime les permissions ajoutées en Phase B. L'analyste ne récupère jamais `incidents.create.from_alert` : ce droit contredisait déjà la décision validée en Phase 6.

## 9. Limites

- Pas d'écran dashboard ni d'écran Flutter.
- Zone de profil toujours déclarative.
- Seuils toujours expérimentaux.
- Scheduler toujours désactivé.

## 10. Prochaine étape

Attendre la revue de Martial. Ne pas fusionner. Ne pas commencer les Phases C ou D.
