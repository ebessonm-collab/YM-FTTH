# Serveur de mesure

## Rôle

Recevoir directement les tests de connectivité lancés depuis le téléphone : débit descendant, débit montant, latence, jitter et perte de paquets, autant que la mesure le permet.

Laravel crée la session et un jeton à durée limitée. Le téléphone parle ensuite à ce serveur. Les résultats retournent à l'API Laravel.

Ce serveur ne produit pas le diagnostic et ne conclut pas à une panne opérateur.

## État

Phase 0 : dossier réservé, contrat initial dans [docs/04-contrats-api.md](../docs/04-contrats-api.md), variables dans [`.env.example`](.env.example).  
Le serveur n'est pas encore implémenté.

## Phase 1

Pas encore de serveur fonctionnel. La Phase 1 documente seulement l'URL prévue, `http://127.0.0.1:8080`. L'implémentation appartient à la Phase 3.

Le choix de technologie (service dédié léger, ou outil de mesure existant encapsulé) est à confirmer avant la Phase 3. Il devra permettre un test réel depuis le téléphone, sans faire transiter la charge de mesure par Laravel.
