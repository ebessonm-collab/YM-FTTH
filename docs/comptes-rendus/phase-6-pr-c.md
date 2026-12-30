# Compte rendu — Phase 6 PR C

## 1. Objectif

Ajouter le job d'évaluation, la persistance des épisodes candidats, l'API opérateur et la qualification humaine, sans incident ni dashboard.

## 2. Travail effectué

- Commande `correlation:evaluate` et job `CorrelateZoneWindowJob`.
- Planification Laravel selon `evaluation_interval_minutes`, désactivée par défaut (`CORRELATION_SCHEDULER_ENABLED=false`).
- Épisodes : nouvelle, persistante seulement après observations positives consécutives, disparue, nouvel épisode après clôture.
- Idempotence et verrou concurrent.
- Routes opérateur de lecture, confirmation et rejet.
- Journal `alert_events` append-only et `AuditLogger`.
- Limite `zone_declaree_profil` exposée sur chaque alerte. La zone déclarée est acceptée pour le prototype, sans être présentée comme une localisation physique vérifiée.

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

Épisodes, concurrence, seuils, exclusions, permissions, isolation de zone, absence d'incident, agrégats sans donnée personnelle.

## 6. Résultats

- `php artisan test` : 190 tests, 931 assertions, tous verts.
- migrations PostgreSQL/PostGIS : `migrate:fresh` vert.
- `go test ./...` : vert.
- `flutter analyze` : aucun problème.
- `flutter test` : 7 tests verts.
- dashboard : 3 tests Vitest verts, build vert.

## 7. Problèmes

La persistance comptait toutes les observations positives de l'épisode. Le planificateur était inscrit sans activation explicite.

## 8. Solutions

Persistance séparée du moteur PR B. Qualification humaine obligatoire. Confirmation distincte d'un incident. Persistance limitée aux observations positives consécutives. Planificateur désactivé par défaut.

## 9. Limites

Zone de profil déclarative, acceptée pour le prototype et jamais présentée comme une localisation physique vérifiée. Une validation fiable de l'appartenance à une zone sera nécessaire avant la mise en production. Pas de dashboard. Pas d'incident. Seuils expérimentaux.

## 10. Prochaine étape

Attendre la revue finale de Martial. Ne pas fusionner. Ne pas commencer la PR D.
