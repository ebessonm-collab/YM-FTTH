# Conventions — Moov Connect AI

**Phase :** 0 — Cadrage  
**Langue de la documentation et des messages destinés à Martial :** français  
**Langue du code :** anglais pour les identifiants techniques, français pour les libellés visibles par l'utilisateur

## 1. Code

- Respecter les conventions de chaque écosystème : PSR-12 et style Laravel, `dart format`, ESLint + Prettier pour Vue.js, PEP 8 pour Python.
- Un module Laravel = un dossier de domaine, pas une logique dupliquée entre contrôleurs.
- Les contrôleurs restent minces : validation, autorisation, appel d'un service, réponse.
- Les règles de diagnostic et les seuils vivent dans une configuration versionnée, pas dans l'interface.
- Toute donnée de démonstration porte un marqueur `is_simulated` ou un équivalent visible.
- Ne jamais coder en dur un seuil présenté comme contractuel Moov Africa.

## 2. Nommage

| Élément | Convention | Exemple |
| --- | --- | --- |
| Tables | `snake_case`, pluriel | `test_sessions` |
| Colonnes | `snake_case` | `started_at` |
| Clés primaires | `id` UUID recommandé | `id` |
| Modèles Laravel | `PascalCase` singulier | `TestSession` |
| Endpoints | `kebab-case` ou noms du contrat | `/api/v1/tests/{id}/results` |
| Variables d'environnement | `UPPER_SNAKE_CASE` | `DEMO_MODE` |
| Composants Vue | `PascalCase` | `AlertDetailPanel.vue` |
| Fichiers Dart | `snake_case` | `diagnosis_result_page.dart` |
| Branches | voir section 3 | `feature/phase-1-socle` |

Identifiants métier stables :

- `report` : signalement
- `alert` : alerte
- `incident` : incident
- `test_session` : session de diagnostic
- `diagnosis_run` : exécution de diagnostic

## 3. Branches Git

- `main` : base stable, documentation Phase 0 puis incréments testés.
- `feature/<sujet>` : une fonctionnalité ou une phase.
- `fix/<sujet>` : correction.
- `docs/<sujet>` : documentation seule.

Les branches d'agent distant peuvent suivre le préfixe imposé par l'outil (`cursor/...`). Les branches de travail de Martial peuvent suivre `feature/...`.

Une branche correspond à un sujet. La fusion vers `main` se fait par pull request.

## 4. Commits

Format :

```
type(portee): résumé à l'infinitif ou au présent
```

Types : `feat`, `fix`, `docs`, `chore`, `test`, `refactor`.

Exemples :

- `docs(phase-0): ajouter le cadrage et l'arborescence`
- `feat(auth): permettre la connexion abonné`

Un commit ne mélange pas une fonctionnalité non testée et une annonce de fin de phase.

## 5. Tests

- Une fonctionnalité n'est marquée terminée dans [06-suivi-fonctionnalites.md](06-suivi-fonctionnalites.md) qu'après un test réussi.
- Backend : tests Feature sur les endpoints critiques, tests Unit sur les règles de diagnostic.
- Mobile et dashboard : au minimum un parcours manuel documenté tant que les tests d'interface ne sont pas en place, puis tests automatisés dès que le socle existe.
- Les jeux de test utilisent des données fictives.
- Un test de mesure réel vers le serveur de mesure du prototype est exigé par les critères d'acceptation. Un résultat injecté à la main ne remplace pas ce test, sauf s'il est explicitement présenté comme simulation.

## 6. Erreurs API

Format d'erreur unique, détaillé dans [04-contrats-api.md](04-contrats-api.md) :

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Les données envoyées sont invalides.",
    "details": {
      "email": ["Le champ email est obligatoire."]
    },
    "request_id": "9f3c2a1e-6b70-4d2a-9c11-0b7e4d8a21f0"
  }
}
```

Règles :

- `400` requête mal formée, `401` non authentifié, `403` interdit, `404` absent ou non visible, `409` conflit, `419` jeton CSRF invalide, `422` validation, `429` trop de requêtes, `500` erreur interne.
- Le message utilisateur est compréhensible et ne révèle pas de détail interne.
- Les détails techniques vont dans les journaux, avec `request_id`.
- Une erreur de serveur de mesure produit un diagnostic `test_invalide_ou_serveur_indisponible`, pas une panne opérateur.

## 7. Données personnelles

- Collecter le minimum : identité de compte, profil utile au diagnostic, zone choisie ou autorisée, mesures nécessaires.
- Consentement explicite pour toute donnée facultative, y compris une localisation plus précise.
- Pas d'adresse exacte enregistrée par défaut.
- Pas d'identité personnelle dans le dashboard, sauf besoin opérationnel justifié et rôle autorisé. Les vues d'analyse utilisent des identifiants techniques ou des agrégats.
- Durées de conservation à fixer avant la Phase 9. Proposition initiale : mesures brutes 12 mois en démo, journaux d'audit 12 mois, pièces jointes de signalement 6 mois après clôture. Ces durées restent à valider.
- Droit de rectification et de suppression : prévu dès le modèle, implémenté avec le profil.
- Séparer autant que possible `users` / `user_profiles` des tables analytiques.
- Les pièces jointes sont stockées hors racine web, avec contrôle d'accès.
- Les secrets, jetons et mots de passe ne sont jamais journalisés.

## 8. Documentation

- Toute décision technique importante est écrite dans `docs/`.
- Le README racine est mis à jour après chaque phase.
- Les documents restent alignés sur l'implémentation réelle. Une API non codée reste marquée comme contrat.
- Les diagrammes Mermaid des documents d'architecture doivent rester lisibles sur GitHub.

## 9. Qualité de démonstration

- Une simulation est toujours nommée comme telle.
- Une hypothèse n'est jamais affichée comme une panne confirmée.
- Une qualité mesurée depuis le téléphone n'est jamais affichée comme une mesure officielle Moov.
- Le scénario de démonstration ne doit pas cacher une intervention manuelle dans une étape présentée comme automatique.
