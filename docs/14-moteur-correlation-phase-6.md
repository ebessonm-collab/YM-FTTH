# Moteur de corrélation collective — Phase 6 PR B

**Statut :** moteur déterministe implémenté. Aucune alerte n'est générée.  
**Base :** `main` au commit `43e04345`.  
**Référence PR A :** [13-fondations-correlation-phase-6.md](13-fondations-correlation-phase-6.md).

Ce document décrit le calcul d'une évaluation de zone. Les seuils sont expérimentaux et configurables. Ce ne sont pas des seuils officiels de Moov Africa.

## 1. Objectif

Le moteur analyse, pour une zone et un instant T :

- les sessions de mesure terminées ;
- les diagnostics individuels déjà calculés ;
- les signalements soumis.

Il produit un résultat structuré. Il n'écrit rien dans `alerts`, `alert_observations`, `incidents` ou `incident_reports`. Il n'ouvre aucune route et ne planifie aucun job.

## 2. Paramètres

Les valeurs viennent exclusivement de `correlation_settings`.

| Paramètre | Valeur initiale |
| --- | --- |
| `min_distinct_subscribers` | 10 |
| `min_abnormal_ratio` | 0.40 |
| `observation_window_minutes` | 15 |
| `evaluation_interval_minutes` | 5 |
| `persistence_min_observations` | 2 |
| `disappearance_missed_evaluations` | 2 |
| `config_version` | `2026-12-30-c1` |

`persistence_min_observations`, `disappearance_missed_evaluations` et `evaluation_interval_minutes` sont lus pour le versionnement, mais la PR B n'évalue qu'un instant isolé. Le regroupement en épisodes appartient aux PR suivantes.

Le seeder ne remplace jamais une valeur déjà personnalisée.

## 3. Fenêtre temporelle

Pour une évaluation à l'instant T, en UTC :

- début = T − `observation_window_minutes` ;
- fin = T ;
- bornes **incluses** : un événement exactement à T−15 min ou exactement à T est retenu ;
- un événement à T−15 min − 1 s, ou après T, est exclu.

Horodatages métier :

- session : `finished_at` d'une session `completed` ;
- signalement : `created_at`, qui est l'instant de soumission.

`created_at` d'une session n'est pas utilisé.

## 4. Fiabilité de la zone — correction minimale

Une `geographic_zone_id` non nulle n'est pas automatiquement fiable.

Constat :

- `POST /tests` accepte un `zone_id` client, sinon copie la zone du profil ;
- `POST /tests/{id}/results` pouvait encore recevoir un `zone_id` et modifier la session ;
- le profil lui-même peut être mis à jour par l'abonné parmi les zones autorisées ;
- un signalement hérite de la session, puis du profil, ou d'une affectation opérateur `zone_assigned`.

Correction minimale de cette PR :

- nouvelle colonne `test_sessions.zone_source` : `profile`, `client` ou `none` ;
- si le client fournit `zone_id`, la source est `client` ;
- si la zone est copiée du profil sans `zone_id` client, la source est `profile` ;
- une session historique sans `zone_source` reste non fiable.

Une session n'est admissible que si `zone_source=profile` et si la zone existe.

Un signalement n'est admissible que si :

1. un opérateur l'a affecté (`zone_assigned`), ou
2. il est lié à une session de source `profile` de la même zone, ou
3. il n'a pas de session, sa zone est affectée, et cette zone est celle du profil serveur actuel.

Une zone fournie seulement par le client ne suffit pas. Aucune sous-zone, aucun GPS, aucun nouvel identifiant d'infrastructure n'est créé.

Limite restante : la zone de profil reste déclarative. Elle n'est pas une preuve d'adresse. L'activation d'alertes automatiques devra encore décider si cette déclaration suffit hors prototype.

## 5. Admissibilité des mesures

Réutilisation du diagnostic individuel. Les règles R1 à R10 ne sont pas réécrites.

Une session est admissible si :

- statut `completed` et `finished_at` dans la fenêtre ;
- zone fiable ;
- mesure présente avec débits et latence non nuls ;
- `measurement_server_status=ok` et source `go_measurement_server` ;
- diagnostic `conclusive`.

Exclusions :

- serveur `unknown`, `unavailable` ou `degraded` ;
- source d'état serveur non fiable ;
- diagnostic absent, inconclusif ou inexploitable ;
- session en cours, expirée, invalide ou incomplète ;
- mesure nulle : jamais une preuve de panne.

Un diagnostic `degradation_probable_wifi` est admissible, donc compté dans `sample_size`, mais il n'est pas une anomalie collective d'accès.

Anomalies techniques d'accès : `degradation_probable_connexion`, `latence_anormale`.

## 6. Admissibilité des signalements

Un signalement est une observation subjective, pas une panne confirmée.

Exclusions : suppression logique, statut `rejete`, zone non fiable.

Catégories retenues comme signal d'accès : `debit_faible`, `latence`, `coupures_ressenties`.  
`wifi` n'est pas assimilé à une anomalie d'accès.  
`autre` n'est pas interprété comme une dégradation réseau.

Si `qualified_category` est renseignée, elle prime sur `category`. Le texte libre n'est jamais lu par le moteur.

## 7. Agrégation et formules

Par zone, chaque abonné compte au plus une fois.

- `sample_size` : abonnés distincts ayant au moins une donnée admissible ;
- `distinct_subscribers` : abonnés distincts ayant au moins un signal anormal admissible ;
- `abnormal_ratio` = `distinct_subscribers / sample_size` si `sample_size > 0`, sinon `null`.

Les nombres `technical_signal_count` et `report_signal_count` comptent les observations, pas les abonnés.

Un même abonné présent dans les deux sources ne compte qu'une fois. S'il est anormal dans les deux, il contribue aux deux compteurs de source, sans doubler le numérateur.

Seuils atteints si :

1. `sample_size >= min_distinct_subscribers` ;
2. `abnormal_ratio >= min_abnormal_ratio`.

Le moteur explique un refus : `absence_de_donnees`, `seuil_abonnes_non_atteint`, `seuil_ratio_non_atteint`, `donnees_mixtes_non_melangees`.

## 8. Simulation

- uniquement des données simulées : `is_simulated=true` et libellé `Simulation — données fictives` ;
- uniquement des données réelles : pas de libellé de simulation ;
- mélange : `mixed_data=true`, aucun candidat, pas de fusion silencieuse.

## 9. Résultat

`ZoneEvaluationResult` expose notamment : zone, instant, fenêtre, version de configuration, `sample_size`, `distinct_subscribers`, ratio, compteurs de signaux, contribution des sources, état des seuils, raisons, exclusions, caractère simulé.

Aucun nom, e-mail, téléphone, identifiant d'abonné ou description libre n'y figure.

## 10. Hors périmètre

- job ou commande périodique ;
- écriture d'alertes ;
- routes et écrans d'alertes ;
- confirmation ou rejet ;
- transformation en incident ;
- Phase 7.
