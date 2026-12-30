# Compte rendu — Préparation Phase 5

## 1. Objectif de la phase

Rédiger puis faire valider la conception des signalements avant tout code. Martial a validé les 14 décisions et demandé quatre précisions avant fusion.

## 2. Travail effectué

- Vérification préalable : la PR #6 est fusionnée dans `main` au commit `0dfe75d8`.
- Première conception dans `docs/12-conception-signalements.md`.
- Relecture de Martial : 14 décisions validées.
- Précisions intégrées : pièces jointes, anti-doublon PostgreSQL, historique append-only, zone manquante.
- Garde-fous rappelés : pas d'`incident_reports`, pas d'alerte automatique, pas de panne physique confirmée, pas d'accès interzone, pas de nom ni d'e-mail dans la liste opérateur, pas de réentraînement.
- `docs/04` et `docs/05` alignés sur la conception validée.
- Aucune migration, aucun contrôleur, aucun écran métier.

## 3. Architecture ou fichiers concernés

- `docs/12-conception-signalements.md`
- `docs/04-contrats-api.md`
- `docs/05-ambiguites-et-risques.md`
- `docs/06-suivi-fonctionnalites.md`
- README
- ce compte rendu

## 4. Commandes exécutées

```bash
git fetch origin main
```

Aucun test applicatif n'est requis pour une conception documentaire. La CI de la PR vérifie que le dépôt reste vert.

## 5. Tests réalisés

Aucun test métier Phase 5. Le plan de tests, y compris concurrence, pièces jointes et append-only, est dans `docs/12` section 10.

## 6. Résultats des tests

Non applicable au code Phase 5. La CI de cette PR documentaire doit rester verte.

## 7. Problèmes rencontrés

- une vérification applicative seule ne protège pas contre deux créations simultanées ;
- un historique sans trigger peut encore être modifié en SQL ;
- un profil sans zone ne doit pas recevoir une zone inventée ;
- la suppression de compte ne doit pas effacer l'historique.

## 8. Solutions apportées

- index unique partiel PostgreSQL et traduction `23505` → `409` ;
- trigger `BEFORE UPDATE OR DELETE`, modèle qui refuse update/delete, transaction `FOR UPDATE` ;
- `zone_assignment=non_affecte`, file réservée à `reports.read.all` ;
- conservation de `report_events` en `RESTRICT`, signalée comme point d'attention RGPD.

## 9. Limites restantes

- code Phase 5 non commencé, prévu dans une PR séparée ;
- durées de conservation à valider avant la Phase 9 ;
- test téléphone toujours à faire par Martial ;
- Phase 6 non commencée.

## 10. Prochaine étape

Faire relire ces précisions. Ne pas fusionner dans cette étape. Ne pas commencer l'implémentation ni la Phase 6.
