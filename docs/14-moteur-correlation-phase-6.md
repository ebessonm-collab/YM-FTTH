# Moteur de corrélation collective — Phase 6 PR B

**Statut :** moteur déterministe de la PR B. La PR C persiste les épisodes candidats sans confirmer automatiquement. La PR D affiche ces alertes dans le dashboard Vue. La Phase A rend immuable la nature simulée ou réelle d'un épisode. Le moteur `6.1.0` évalue les données réelles et simulées dans des périmètres distincts.  
**Base :** `main` au commit `43e04345`.  
**Référence PR A :** [13-fondations-correlation-phase-6.md](13-fondations-correlation-phase-6.md).

Ce document décrit le calcul d'une évaluation de zone. Les seuils sont expérimentaux et configurables. Ce ne sont pas des seuils officiels de Moov Africa.

## 1. Objectif

Le moteur analyse, pour une zone et un instant T :

- les sessions de mesure terminées ;
- les diagnostics individuels déjà calculés ;
- les signalements soumis.

Il produit un résultat structuré. Le calcul lui-même n'écrit rien. La PR C appelle ce moteur, puis persiste un épisode candidat. Aucun incident n'est créé.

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

### 4.1. Signification de `zone_source`

| Valeur | Signification |
| --- | --- |
| `profile` | Zone déclarée dans le profil utilisateur et copiée sur la session par le serveur |
| `client` | Zone explicitement transmise par l'application à la création |
| `none` | Aucune zone disponible |

`profile` n'est **pas** une localisation physique vérifiée. L'abonné peut modifier son profil. Cette valeur signifie uniquement : « Zone déclarée dans le profil utilisateur et affectée à la session par le serveur. » Elle ne doit jamais être présentée comme une position géographique certifiée.

Aucun GPS, aucune sous-zone, aucune géolocalisation automatique n'est introduit.

### 4.2. Immutabilité après création

La zone est déterminée uniquement à la création de la session.

`POST /tests/{id}/results` ne modifie plus `geographic_zone_id` ni `zone_source`. Si le client transmet encore `zone_id` à ce moment, le champ est **ignoré**. Flutter n'envoie pas ce champ : `mobile/lib/measurement_api.dart` crée la session avec `POST /tests` et un corps vide `{}`, puis envoie les résultats sans `zone_id`. Ignorer le champ conserve le contrat API sans permettre de remplacer la zone initiale.

Une zone transmise à la création reste `client`, même si elle correspond au profil. Elle n'est jamais transformée en `profile`.

### 4.3. Sessions historiques

Une session dont `zone_source` est absent, nul ou non déterminable reste exclue. Aucune migration ne leur attribue artificiellement `profile`.

### 4.4. Admissibilité géographique

Une session n'est admissible que si `zone_source=profile` et si la zone existe.

Un signalement n'est admissible géographiquement que si :

1. un opérateur l'a affecté (`zone_assigned`), ou
2. il est lié à une session de source `profile` de la même zone, ou
3. il n'a pas de session, sa zone est affectée, et cette zone est celle du profil serveur actuel.

Une zone fournie seulement par le client ne suffit pas.

Pour le prototype, Martial valide l'utilisation de la zone déclarée dans le profil. Cette zone n'est jamais présentée comme une localisation physique vérifiée. Une validation fiable de l'appartenance à une zone sera nécessaire avant la mise en production.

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

Exclusions générales : suppression logique, statut `rejete`, zone non fiable.

| Catégorie | Admissible pour la corrélation d'accès |
| --- | --- |
| `debit_faible` | oui |
| `latence` | oui |
| `coupures_ressenties` | oui |
| `wifi` | non |
| `autre` | non |

Les signalements `wifi` et `autre` ne contribuent ni à `sample_size`, ni à `distinct_subscribers`, ni à `abnormal_ratio`. Ils sont exclus avec `signalement_wifi_exclu` ou `signalement_autre_exclu`.

Cas :

- Wi-Fi seul ou `autre` seul : l'abonné n'entre pas dans la population à cause de ce signalement ;
- Wi-Fi + mesure technique admissible : l'abonné peut entrer grâce à la mesure ; le signalement Wi-Fi n'est pas une anomalie d'accès ;
- `autre` + signalement admissible : l'abonné est compté une seule fois grâce au signalement admissible.

Si `qualified_category` est renseignée, elle prime sur `category`. Une qualification opérateur n'est pas contournée. Le texte libre n'est jamais lu : des mots comme « débit », « coupure » ou « latence » dans la description ne rendent jamais un signalement admissible.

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

Version du moteur : `6.1.0`.

- une évaluation réelle ne prend en compte que les données réelles admissibles ;
- une évaluation simulée ne prend en compte que les données simulées admissibles ;
- les données de nature opposée sont exclues du calcul (`nature_opposee_exclue`) ;
- les seuils de nombre minimal d'abonnés et de proportion anormale s'appliquent après ce filtrage ;
- un périmètre simulé suffisant porte `is_simulated=true` et le libellé `Simulation — données fictives` ;
- un périmètre réel suffisant ne porte pas de libellé de simulation ;
- une fenêtre mixte n'interdit plus, à elle seule, un candidat : chaque périmètre peut être candidat indépendamment.

## 9. Résultat

`ZoneEvaluationResult` expose notamment : zone, instant, fenêtre, version de configuration, `sample_size`, `distinct_subscribers`, ratio, compteurs de signaux, contribution des sources, état des seuils, raisons, exclusions, caractère simulé.

Aucun nom, e-mail, téléphone, identifiant d'abonné ou description libre n'y figure.

## 10. PR C — épisodes, job et qualification

Le job `CorrelateZoneWindowJob` et la commande `correlation:evaluate` appellent le moteur sans le réécrire. L'exécution manuelle reste toujours possible.

Le planificateur automatique est désactivé par défaut (`CORRELATION_SCHEDULER_ENABLED=false`). Il ne s'inscrit que si cette variable vaut `true`. L'intervalle lu en base reste 5 minutes par défaut. `withoutOverlapping()` reste actif.

Une alerte est un épisode :

- première observation positive : `status=a_qualifier`, `observation_state=nouvelle` ;
- observations positives **consécutives** les plus récentes atteignant `persistence_min_observations` : même épisode, `persistante` ;
- une observation négative interrompt la séquence positive ; l'épisode reste `nouvelle` tant que deux positives consécutives ne sont pas revenues ;
- disparition après `disappearance_missed_evaluations` évaluations négatives consécutives : `disparue`, `episode_state=ended` ;
- nouvelle anomalie ensuite : nouvel épisode distinct.

La qualification humaine (`a_qualifier`, `confirmee`, `rejetee`) reste indépendante de l'état d'observation.

Idempotence : verrou transactionnel, index unique partiel des épisodes actifs, unicité `(alert_id, observed_at)`. Rejouer la même évaluation ne crée rien. Deux jobs concurrents n'ouvrent qu'un épisode actif.

Une alerte n'est jamais confirmée automatiquement. Support et superviseur qualifient dans leur zone. L'analyste lit seulement. L'administrateur a une lecture globale.

Chaque alerte porte `zone_declaree_profil` : la zone vient du profil déclaré, ce n'est pas une position certifiée. Pour le prototype, cette zone déclarée est acceptée. Une validation fiable de l'appartenance à une zone sera nécessaire avant la mise en production.

Les seuils 10 / 40 % / 15 min / 5 min et les paramètres de persistance restent expérimentaux.

## 11. PR D — dashboard Vue minimal

Le dashboard consomme uniquement l'API opérateur existante, avec la session cookie Sanctum.

- `/alerts` : liste des alertes visibles selon le rôle ;
- `/alerts/:id` : preuves agrégées, observations, journal `alert_events`, provenance de zone ;
- la preuve affichée est celle dont `payload.window_ended_at` correspond à l'observation la plus récente ; l'API n'expose pas de date propre sur `evidence` ;
- une transition de statut n'est affichée que si `from_status` et `to_status` diffèrent ;
- confirmation et rejet réservés aux permissions `alerts.confirm` et `alerts.reject` ;
- l'analyste lit seulement ;
- une alerte simulée affiche « Simulation — données fictives » sur sa ligne de liste, et en bandeau de détail seulement si `is_simulated === true` ;
- la liste n'affiche pas de bandeau global de simulation, afin de ne pas laisser croire que toutes les alertes sont fictives ;
- `meta.demo_mode` n'est jamais utilisé pour déduire qu'une alerte est simulée ;
- la zone reste déclarative : « Zone déclarée dans le profil — ce n'est pas une localisation physique vérifiée. » ;
- une alerte reste un signal à qualifier, jamais un incident confirmé ;
- les seuils restent expérimentaux ;
- les codes API restent inchangés ; le dashboard affiche des libellés français ;
- `sample_size` est affiché comme « Abonnés évalués » ; `distinct_subscribers` comme « Abonnés en anomalie » ;
- les dates ISO UTC de l'API sont affichées en heure d'Abidjan (UTC).

Aucun nom, e-mail ou téléphone d'abonné n'est affiché. Il n'y a pas de carte.

### Règle appliquée — séparation des natures et `source_changed`

La nature `is_simulated` et le `simulation_label` d'un épisode sont immuables. `refreshEpisode()` ne les réécrit plus.

Les décisions 1 et 2 coexistent ainsi, après filtrage par nature.

**Décision 2 — fenêtre mixte.** Si l'épisode conserve au moins une donnée admissible de sa propre nature, la présence de données de nature opposée ne déclenche rien. Ces données opposées sont exclues du calcul. Si, après filtrage, le périmètre de l'épisode a moins d'abonnés distincts que le minimum, l'évaluation est insuffisante après filtrage : ce n'est pas une évaluation négative. Elle n'augmente pas le compteur de disparitions, ne clôture pas l'épisode et ne réinitialise pas sa persistance.

**Décision 1 — vrai changement de nature.** `source_changed` ne s'applique que si le périmètre filtré de l'épisode a `sample_size=0` et que l'autre nature a au moins un abonné admissible. L'évaluation de l'autre nature est alors admissible. Si elle est sous le seuil d'ouverture, l'épisode est clos immédiatement avec `source_changed`, sans attendre deux évaluations négatives, sans rattacher les nouvelles observations à l'ancien épisode, et sans ouvrir de nouvel épisode. Si l'autre nature satisfait indépendamment les seuils, l'ancien épisode est clos de la même façon et un nouvel épisode `a_qualifier` s'ouvre pour cette autre nature.

Une simple donnée de nature opposée dans une fenêtre où l'épisode a encore ses propres données n'est donc pas une évaluation de nature différente au sens de la décision 1.

Une évaluation vide des deux natures (`sample_size=0` partout) reste une évaluation négative de même nature. La disparition après deux telles évaluations reste inchangée.

La clôture `source_changed` pose `episode_state=ended` et `observation_state=source_changed`. L'événement append-only `episode_ended` porte le motif `source_changed`. La qualification humaine de l'ancien épisode reste sur cet épisode.

Une zone peut avoir simultanément un épisode réel actif et un épisode simulé actif. L'index unique partiel porte sur `(geographic_zone_id, alert_type, rule_code, is_simulated)`. Cette modification d'index est une décision à valider par Martial.

`CORRELATION_SCHEDULER_ENABLED=false` reste la valeur par défaut. Aucune alerte réelle n'est activée par cette règle.

## 12. Hors périmètre

- transformation alerte → incident ;
- carte et dashboard métier complet (Phase 7) ;
- notifications externes.
