# Module Correlation

Phase 6 — PR C.

Le moteur PR B évalue une zone. Le job persiste des épisodes candidats.
Aucune alerte n'est confirmée automatiquement. Aucun incident n'est créé.

Les valeurs 10 abonnés et 40 % sont expérimentales.
Ce ne sont pas des seuils officiels de Moov Africa.

Le moteur `6.1.0` évalue séparément les données réelles et simulées.
La nature simulée ou réelle d'un épisode est immuable.
Une fenêtre mixte ne déclenche pas `source_changed` tant que l'épisode
conserve des données de sa propre nature.
`source_changed` reste réservé au vrai changement de nature, lorsque
l'épisode n'a plus aucune donnée admissible de sa nature.
L'ancien épisode est alors clos. Un nouvel épisode `a_qualifier` n'est
ouvert que si l'autre périmètre satisfait indépendamment les seuils.
Si l'autre périmètre reste sous le seuil, aucun nouvel épisode n'est ouvert.

La zone utilisée est une zone déclarée de profil, pas une position certifiée.
