# Compte rendu — Préparation Phase 5

## 1. Objectif de la phase

Rédiger la conception des signalements avant tout code, comme pour la Phase 4. Martial valide d'abord le périmètre, le cycle de vie, les contrats et les décisions ouvertes.

## 2. Travail effectué

- Vérification préalable : la PR #6 est fusionnée dans `main` au commit `0dfe75d8`, après 8 vérifications CI vertes.
- Lecture du dossier (module signalement, rôles support, parcours étapes 7 à 15), des contrats, des décisions Phase 4 et du schéma déjà en place.
- Rédaction de `docs/12-conception-signalements.md`.
- Mise à jour de `docs/04` et `docs/05` en propositions, non validées.
- Aucune migration, aucun contrôleur, aucun écran métier.

## 3. Architecture ou fichiers concernés

- `docs/12-conception-signalements.md`
- `docs/04-contrats-api.md` (ajouts marqués proposition)
- `docs/05-ambiguites-et-risques.md`
- `docs/06-suivi-fonctionnalites.md`
- `docs/README.md`, README racine
- ce compte rendu

## 4. Commandes exécutées

```bash
git fetch origin main
git checkout main
git pull origin main
```

Aucun test applicatif n'est requis pour une conception documentaire. La CI de la PR vérifie que le dépôt reste vert.

## 5. Tests réalisés

Aucun test métier Phase 5 : le code n'est pas commencé. Le plan de tests est dans `docs/12`, section 10.

## 6. Résultats des tests

Non applicable au code Phase 5. La CI de cette PR documentaire est attendue verte sur le socle existant.

## 7. Problèmes rencontrés

- `reports.read.any` lit aujourd'hui tous les signalements, sans filtre de zone ;
- le dossier demande des pièces jointes et des notifications, sans format ni canal déjà codé ;
- le parcours de démonstration mélange signalement (Phase 5) et incident collectif (Phases 6 et 7).

## 8. Solutions apportées

- conception qui reprend l'isolation de zone de la Phase 4 ;
- notifications limitées à l'in-app ;
- `incident_reports` laissé inutilisé jusqu'à une validation humaine ultérieure ;
- décisions numérotées avec recommandation.

## 9. Limites restantes

- conception non encore validée par Martial ;
- code Phase 5 non commencé ;
- test téléphone toujours à faire par Martial ;
- Phase 6 non commencée.

## 10. Prochaine étape

Attendre la validation de Martial sur les 14 décisions de `docs/12`. Ne pas coder la Phase 5 avant cette validation. Ne pas commencer la Phase 6.
