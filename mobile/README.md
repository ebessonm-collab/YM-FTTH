# Mobile — Application Flutter

## Rôle

Application abonné : authentification, tableau de bord, lancement des tests, collecte des informations autorisées, diagnostics, historique, signalements et notifications.

Les tests de débit, latence et perte s'adressent directement au serveur de mesure. L'application envoie ensuite les résultats à l'API Laravel.

Un résultat mesuré depuis le téléphone n'est pas une mesure officielle de Moov.

## État

Phase 0 : dossier réservé, variables d'exemple dans [`.env.example`](.env.example).  
Le projet Flutter n'est pas encore créé.

## Phase 1

- Créer le projet Flutter dans ce dossier.
- Afficher un écran de socle qui appelle `GET /api/v1/health`.
- Prévoir l'URL d'API : `http://10.0.2.2:8000/api/v1` sur émulateur Android, `http://127.0.0.1:8000/api/v1` seulement si le client tourne sur la même machine.

Cible proposée pour le démarrage : Android.

Voir [docs/02-environnements.md](../docs/02-environnements.md).
