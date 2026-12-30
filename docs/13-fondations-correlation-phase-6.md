# Fondations de corrélation — Phase 6 PR A

**Statut :** structures préparées. La détection collective n'est pas opérationnelle.  
**Base :** `main` au commit `c65e3076`.

Cette PR A ajoute les modèles, paramètres, index et permissions nécessaires à la suite de la Phase 6. Elle ne calcule aucune anomalie, ne crée aucun job et n'ouvre aucune route d'alerte.

## Structures

Les tables `alerts`, `alert_evidence`, `alert_comments`, `incident_alerts` et `model_versions` existaient déjà. Elles n'ont pas été recréées.

Ajouts additifs sur `alerts` :

- `rule_code`, `config_version`
- `episode_state` : `active` ou `ended`
- `observation_state` : `nouvelle`, `persistante`, `disparue`
- `window_started_at`, `last_observed_at`, `ended_at`
- `simulation_label`

Nouvelle table `alert_observations` : observations agrégées d'un épisode, sans identité d'abonné.

Modèles : `Alert`, `AlertEvidence`, `AlertComment`, `AlertObservation`, `CorrelationSetting`.

## Paramètres de corrélation

Table dédiée `correlation_settings`, distincte de `diagnosis_settings`.

Valeurs initiales expérimentales, configurables et versionnées :

| Paramètre | Valeur initiale |
| --- | --- |
| `min_distinct_subscribers` | 10 |
| `min_abnormal_ratio` | 0.40 |
| `observation_window_minutes` | 15 |
| `evaluation_interval_minutes` | 5 |
| `persistence_min_observations` | 2 |
| `disappearance_missed_evaluations` | 2 |
| `rule_collective_measurements_enabled` | 1 |
| `rule_collective_reports_enabled` | 1 |
| `config_version` | `2026-12-30-c1` |

Ces valeurs ne sont pas des seuils officiels de Moov Africa.

Le seeder crée une clé seulement si elle n'existe pas. Une exécution ultérieure de `DatabaseSeeder` ne remplace jamais une valeur déjà personnalisée. Une clé absente est recréée avec sa valeur par défaut.

## Épisodes

Une alerte représente un épisode. Plusieurs épisodes successifs restent possibles pour la même zone et la même règle.

Un index unique partiel empêche seulement deux épisodes **actifs** simultanés pour le même couple zone / type / règle. Il n'interdit pas un nouvel épisode après la fin du précédent.

Les observations futures pourront être rattachées à l'épisode actif. La logique de regroupement n'est pas encore écrite.

## Permissions

- Analyste : lecture seule (`alerts.read`, `alerts.read.zone`). Plus de confirmation ni de rejet.
- Support et superviseur : lecture de zone, confirmation et rejet.
- Administrateur : lecture globale et qualification.

Aucune route de qualification n'est créée dans cette PR.

## Index

- `test_sessions (geographic_zone_id, finished_at)`
- `alerts (geographic_zone_id, status, created_at)`
- `alerts (episode_state, last_observed_at)`
- index unique partiel des épisodes actifs

L'index existant `user_reports (geographic_zone_id, status, created_at)` est conservé, sans doublon.

## Hors périmètre de la PR A

- moteur de corrélation (traité ensuite dans la PR B)
- job de détection
- génération d'alertes
- routes et écrans d'alertes
- transformation alerte → incident
- Phase 7

Un signalement ne crée toujours pas d'alerte.
