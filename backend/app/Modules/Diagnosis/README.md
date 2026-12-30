# Module Diagnosis

Moteur de règles déterministes de la Phase 4, dans le monolithe Laravel.

- règles R1 à R10 selon `docs/11-conception-moteur-diagnostic.md` ;
- seuils dans `config/diagnosis.php` et table `diagnosis_settings` ;
- persistance dans `diagnosis_runs`, `diagnosis_findings` et `recommendations` ;
- aucun modèle ML, aucun service Python.

Le diagnostic produit des hypothèses. Il n'affirme jamais une coupure de fibre.
