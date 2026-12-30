# Compte rendu — Phase 6 PR D

## 1. Objectif

Afficher la liste et le détail des alertes candidates dans le dashboard Vue, avec qualification humaine selon le rôle, sans carte ni incident.

## 2. Travail réalisé

- Écran liste `/alerts` : zone, épisode, observation, qualification, abonnés distincts, ratio, dates, version de configuration.
- Filtre simple par `status`, déjà supporté par `GET /operator/alerts`.
- Écran détail `/alerts/:id` : preuves agrégées, observations, journal `alert_events`, provenance de zone.
- Boutons Confirmer / Rejeter visibles seulement si l'utilisateur a `alerts.confirm` ou `alerts.reject`. L'analyste reste en lecture seule.
- Rejet sans motif bloqué dans l'interface. Les erreurs 403, 404, 409 et 422 du backend sont affichées.
- Bandeau « Simulation — données fictives » uniquement si l'alerte est simulée.
- Mentions obligatoires : zone déclarée, signal à qualifier, seuils expérimentaux.
- Session cookie Sanctum conservée. Aucun jeton dans `localStorage`.

## 3. Fichiers

Voir la PR. Aucun changement des règles PR B/C, des seuils, du planificateur ou des permissions.

## 4. Commandes

```bash
cd web-dashboard && npm run test:unit -- --run
cd web-dashboard && npm run build
cd backend && php artisan test
cd measurement && go test ./...
cd mobile && flutter analyze && flutter test
```

## 5. Tests

Rendu liste et détail, bandeau de simulation, zone déclarée, absence d'identité d'abonné, boutons selon le rôle, rejet sans motif, erreurs 403/409/422/404.

## 6. Résultats

- `php artisan test` : 190 tests, 931 assertions, tous verts.
- `go test ./...` : 18 tests verts.
- `flutter analyze` : aucun problème.
- `flutter test` : 7 tests verts.
- dashboard : 15 tests Vitest verts, build vert.

## 7. Problèmes

Le client API ne conservait pas le code HTTP des erreurs, ce qui empêchait d'afficher proprement 403/404/409/422.

## 8. Solutions

`ApiRequestError` conserve le statut, le code et les détails de validation. Le backend reste la seule autorité.

## 9. Limites

Pas de carte. Pas de conversion alerte → incident. Pas de notification. Zone de profil déclarative, jamais présentée comme une localisation physique vérifiée. Seuils expérimentaux. Le point ouvert `is_simulated` de `refreshEpisode` n'est pas modifié.

## 10. Prochaine étape

Attendre la revue de Martial. Ne pas fusionner. Ne pas commencer la Phase 7.
