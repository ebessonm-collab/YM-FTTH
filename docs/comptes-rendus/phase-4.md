# Compte rendu — Phase 4

## 1. Objectif de la phase

Implémenter le moteur de diagnostic déterministe dans Laravel, module `Diagnosis`, conformément à `docs/11-conception-moteur-diagnostic.md` validé par Martial. Produire des hypothèses explicables, une confiance traçable, des recommandations, et les exposer à l'abonné et aux rôles autorisés. Aucun modèle ML ni service Python.

## 2. Travail effectué

- Vérification préalable : la PR #5 est fusionnée dans `main` au commit `12a9f2a5`, après 8 vérifications CI vertes.
- Moteur R1 à R10, états serveur `unavailable` / `degraded` / `ok`, classes RSSI faible / intermédiaire / correct.
- Comparaison séparée des débits déclarés descendant et montant, seulement s'ils sont renseignés.
- Perte de paquets jamais utilisée, toujours « non disponible ». Variation HTTP en appoint seulement. Aucune conclusion de coupure de fibre.
- Formule de confiance de `docs/11`, paliers en centièmes, groupes comptés une fois, bornes `[0,10 ; 0,82]`, plancher utile `0,35`. Pas de bonus RSSI correct pour `degradation_probable_connexion`.
- Seuils dans `config/diagnosis.php` et table `diagnosis_settings`. `engine_version=4.0.0` et `ruleset_version=2026-12-30-r2` enregistrés avec chaque diagnostic.
- Persistance dans `diagnosis_runs`, `diagnosis_findings` et `recommendations`, avec `evidence[]`.
- Déclenchement après `POST /tests/{id}/results`, sans bloquer l'enregistrement si le diagnostic échoue.
- `GET /api/v1/tests/{id}/diagnosis` protégé par Sanctum, isolation abonné, lecture opérateur selon les rôles.
- Ajout de `declared_download_mbps` et `declared_upload_mbps` au profil, déclaratifs et non vérifiés.
- Flutter : écran de résultat après un test. Dashboard : consultation en lecture seule.
- Documentation `docs/04`, `docs/05`, `docs/06`, README. `docs/11` n'a pas été modifié.

## 3. Architecture ou fichiers concernés

- `backend/app/Modules/Diagnosis/` : moteur, fabrique d'entrée, persistance
- `backend/app/Http/Controllers/Api/V1/DiagnosisController.php`
- migration `diagnosis_settings`, colonnes de `diagnosis_runs`, débits déclarés
- `mobile/` : carte de diagnostic
- `web-dashboard/` : consultation lecture seule
- `docs/04`, `docs/05`, `docs/06`, README
- `scripts/e2e-measurement.sh`

## 4. Commandes exécutées

```bash
git fetch origin main
php artisan migrate --seed
php artisan test
./vendor/bin/pint --dirty
flutter analyze
flutter test
npm run test:unit -- --run
npm run build
go test ./...
docker compose up -d --build
curl http://127.0.0.1:8085/health
curl http://127.0.0.1:8000/api/v1/health
bash scripts/e2e-measurement.sh
```

## 5. Tests réalisés

- tests unitaires PHP des scénarios S1 à S15 avec les valeurs exactes de `docs/11`
- frontières F34 / F35 / F36
- tests des règles R1 à R10 une par une
- tests d'API : accès autorisé, anonyme `401`, autre abonné `404`, compte sans permission `403`, rôles opérateur
- persistance `diagnosis_runs` / findings / recommendations
- échec du diagnostic sans perte de la mesure
- `flutter analyze` et test de l'écran de diagnostic
- dashboard : Vitest et `npm run build`
- mesure locale de bout en bout avec diagnostic produit

## 6. Résultats des tests

- backend : 88 tests, 466 assertions, verts, sur PostgreSQL + PostGIS
- Flutter : analyze sans issue, 6 tests verts
- dashboard : 3 tests Vitest verts, build Vite vert
- Go : tests verts
- health Laravel : `status=ok`, `version=0.4.0`, `postgis=ok`
- health Go : `status=ok`
- e2e local : session `completed`, `is_simulated=false`, perte `non disponible`, diagnostic `connexion_satisfaisante` à `0.45` sur la boucle locale de l'agent, Wi-Fi `unsupported` hors Android

Les débits e2e observés sont ceux de cette machine, pas une mesure Moov Africa ni un résultat de téléphone.

## 7. Problèmes rencontrés

- checkout initial en retard sur `main` ;
- PHP, Composer, Docker, Flutter et PostGIS à installer ;
- `DiagnosisRunner` d'abord `final`, ce qui empêchait le mock du test d'échec non bloquant ;
- le finder Flutter `Hypothèses` matchait aussi le disclaimer.

## 8. Solutions apportées

- fetch de `origin/main` au commit `12a9f2a5` ;
- installation de PHP 8.5.13, Composer 2.11.4, Docker PostGIS 16-3.7 et Flutter 3.50.4 ;
- runner non `final` pour le test d'échec ;
- assertions Flutter sur les libellés exacts de titres.

## 9. Limites restantes

- test téléphone / émulateur à faire par Martial ;
- `POST /tests/{id}/feedback` non implémenté ;
- Laravel n'interroge pas `GET /health` du serveur Go au moment du diagnostic ;
- historique contradictoire et calcul réseau sous serveur `degraded` : choix d'implémentation signalés dans `docs/05`, à valider ;
- perte de paquets toujours non disponible ;
- Phase 5 non commencée.

Points de `docs/11` précisés sans modifier le document :

- R7 « historique contradictoire » n'était pas opérationnel tel quel ;
- S14 calcule une confiance réseau alors que R2/R4 exigent un serveur `ok`.

## 10. Prochaine étape

Attendre la relecture de Martial sur cette PR et les décisions listées ci-dessous. Ne pas commencer la Phase 5.

Décisions à faire valider avant la Phase 5 :

1. Critère d'historique contradictoire R7.
2. Calcul des hypothèses réseau lorsque le serveur est `degraded`.
3. Faut-il interroger `GET /health` du serveur de mesure au moment du diagnostic.
4. Faut-il livrer `POST /tests/{id}/feedback` avant la Phase 5.
5. Consultation dashboard par UUID seulement, sans liste opérateur des tests.
