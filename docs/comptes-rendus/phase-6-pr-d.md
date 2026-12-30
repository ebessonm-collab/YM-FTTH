# Compte rendu — Phase 6 PR D

## 1. Objectif

Afficher la liste et le détail des alertes candidates dans le dashboard Vue, avec qualification humaine selon le rôle, sans carte ni incident.

## 2. Travail réalisé

- Écran liste `/alerts` : zone, épisode, observation, qualification, abonnés évalués, abonnés en anomalie, proportion anormale, dates, version de configuration.
- Filtre simple par `status`, déjà supporté par `GET /operator/alerts`.
- Écran détail `/alerts/:id` : preuve agrégée de l'observation la plus récente, historique complet des observations, journal `alert_events` sans transition identique. L'avertissement de zone déclarée reste dans `AlertNotices`.
- Libellés français pour les codes API, avec repli lisible pour une valeur inconnue.
- Dates ISO UTC affichées en heure d'Abidjan (UTC).
- Boutons Confirmer / Rejeter visibles seulement selon `alerts.confirm` et `alerts.reject`. L'analyste reste en lecture seule.
- Rejet sans motif bloqué dans l'interface. Les erreurs 403, 404, 409 et 422 du backend sont affichées.
- « Simulation — données fictives » affiché par alerte simulée dans la liste, et en bandeau de détail seulement si `is_simulated === true`.
- Mentions obligatoires : zone déclarée, signal à qualifier, seuils expérimentaux.
- Session cookie Sanctum conservée. Aucun jeton dans `localStorage`.

## 3. Fichiers

Voir la PR. Aucun changement des règles PR B/C, des seuils, du planificateur, des permissions ou du backend.

## 4. Commandes

```bash
cd web-dashboard && npm run test:unit -- --run
cd web-dashboard && npm run build
cd backend && php artisan test
cd measurement && go test ./...
cd mobile && flutter analyze && flutter test
```

## 5. Tests

Libellés français, dates d'Abidjan, distinction `sample_size` / `distinct_subscribers`, liste mixte, détail simulé et réel, permissions indépendantes, rejet sans motif, erreurs API, absence d'identité d'abonné, absence de jeton dans `localStorage`, sélection de la preuve la plus récente, journal sans transition identique.

## 6. Résultats

- `php artisan test` : 190 tests, 931 assertions, tous verts.
- `go test ./...` : 18 tests verts.
- `flutter analyze` : aucun problème.
- `flutter test` : 7 tests verts.
- dashboard : 26 tests Vitest verts, build vert. Vitest ne publie pas de compteur d'assertions.

## 7. Problèmes

La liste affichait un bandeau global dès qu'une alerte simulée était présente. Les codes techniques étaient montrés tels quels. `sample_size` et `distinct_subscribers` n'étaient pas distingués. La fixture persistante n'avait qu'une observation. Le détail prenait la première preuve agrégée et affichait une transition identique pour `episode_persisted`.

## 8. Solutions

Simulation individuelle par alerte. Correspondances françaises inspectées dans le backend. Indicateurs séparés. Fixture persistante alignée sur deux observations positives consécutives. La preuve affichée est celle dont `window_ended_at` correspond à l'observation la plus récente. Le journal n'affiche une transition que si les statuts diffèrent. Le backend reste la seule autorité.

## 9. Limites

Pas de carte. Pas de conversion alerte → incident. Pas de notification. Zone de profil déclarative. Seuils expérimentaux. Le backend n'applique pas encore la règle simulé → réel : un changement de source simulée/réelle devra clore l'épisode et en ouvrir un nouveau `a_qualifier` avant activation opérationnelle. Ce point est documenté, sans modification backend dans cette PR.

## 10. Prochaine étape

Attendre la revue indépendante de Martial. Ne pas fusionner. Ne pas commencer la Phase 7.
