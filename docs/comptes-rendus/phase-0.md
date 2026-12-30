# Compte rendu — Phase 0

## 1. Objectif de la phase

Analyser le dossier maître, poser l'architecture, les environnements, les conventions, les premiers contrats API, les risques et l'arborescence, sans générer encore les applications.

## 2. Travail effectué

- dépôt Git initialisé ;
- dossier de lancement versionné ;
- architecture, environnements, conventions, contrats initiaux, ambiguïtés et suivi rédigés ;
- arborescence plate créée : `backend/`, `mobile/`, `web-dashboard/`, `analytics/`, `measurement/`, `infra/`, `data/`, `docs/`, `scripts/` ;
- Docker Compose PostgreSQL + PostGIS préparé.

Le prompt de lancement a ensuite été ajouté dans `docs/00b-prompt-de-lancement.md`. Les livrables qu'il exige et qui manquaient au premier cadrage ont été complétés : analyse critique, vision reformulée, modules et dépendances, modèle conceptuel, plan priorisé, critères d'acceptation de chaque phase.

## 3. Architecture ou fichiers concernés

- `docs/00-dossier-de-lancement.md`
- `docs/00b-prompt-de-lancement.md`
- `docs/01-architecture.md` à `docs/10-plan-et-criteres-acceptation.md`
- `infra/docker-compose.yml`
- README racine et README de composants

## 4. Commandes exécutées

Les commandes de la Phase 0 ont surtout consisté à créer le dépôt, les dossiers et la documentation. Le démarrage de la base était documenté, sans application branchée.

## 5. Tests réalisés

Aucun test applicatif n'existait en Phase 0. La Phase 0 ne livrait pas de code métier.

## 6. Résultats des tests

Non applicable pour des tests applicatifs. La documentation a été relue contre le dossier source. Docker Compose était préparé, puis réellement démarré pendant la Phase 1.

## 7. Problèmes rencontrés

- arborescence du document 11 différente de la mission ;
- liste d'API incomplète ;
- ambiguïté Laravel / Python pour le diagnostic ;
- décisions de socle encore ouvertes à la fin du premier cadrage.

## 8. Solutions apportées

- arborescence plate justifiée, `measurement/` ajouté ;
- contrats API complétés et marqués comme ajouts ;
- risques et décisions listés dans `docs/05-ambiguites-et-risques.md` ;
- Martial a ensuite validé l'arborescence, Laravel 13 + PHP 8.5, Docker Desktop et Android d'abord.

## 9. Limites restantes

- aucune application n'était générée ;
- aucune API n'était implémentée ;
- l'hébergement de démonstration restait ouvert.

## 10. Prochaine étape

Phase 1 : initialiser Laravel, Flutter, Vue.js, brancher PostgreSQL + PostGIS, exposer les premières API de socle et faire communiquer les composants.
