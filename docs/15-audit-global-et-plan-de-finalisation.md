# Audit global et plan de finalisation — Moov Connect AI

**Date :** 30 décembre 2026  
**Base auditée :** `main` au commit `f2c051f93c8b68134ded98e33759ee7a249ec8e1` (fusion de la PR #12)  
**Périmètre :** lecture seule. Aucun code, migration, test ou workflow n'a été modifié pour produire cet audit.  
**Règle :** une fonctionnalité n'est classée « fonctionne réellement » que si une suite a été exécutée. Aucune donnée réelle de Moov Africa n'est inventée. Aucune intégration aux systèmes internes de l'opérateur n'est prétendue.

**Suivi Phase A :** l'audit ci-dessous décrit l'état au moment de la PR #13. La Phase A a ensuite été autorisée. Elle rend immuable la nature simulée ou réelle d'un épisode et sépare les périmètres réel et simulé. Elle est en relecture sur la PR #14. La Phase B n'est pas commencée.

## 1. État réel du projet

Moov Connect AI est un prototype de supervision participative. La chaîne déjà construite est :

mesure → diagnostic → signalement → corrélation collective → alerte candidate → qualification humaine.

La transformation d'une alerte confirmée en incident n'existe pas encore. Le dashboard opérateur n'est pas encore une vue d'ensemble. L'application mobile permet déjà de se connecter, tester, lire un diagnostic et suivre un signalement, sans sélecteur de pièces jointes.

Les PR #1 à #12 sont toutes fusionnées dans `main`. Aucune PR n'est ouverte au moment de cet audit.

| Composant | État réel |
| --- | --- |
| Backend Laravel | API métier des phases 1 à 6 présente et testée |
| PostgreSQL + PostGIS | migrations présentes, tests Feature sur PostgreSQL |
| Serveur Go | mesure indépendante, tests unitaires verts |
| Dashboard Vue | connexion cookie, signalements, diagnostics, alertes |
| Application Flutter | parcours abonné partiel, tests widget avec HTTP simulé |
| Documentation | phases 0 à 6 documentées ; README racine encore arrêté à la Phase 5 |

### Résultats des suites exécutées pour cet audit

| Suite | Résultat exact |
| --- | --- |
| `php artisan test` | 190 tests, 931 assertions, tous verts |
| `go test ./... -count=1` | 18 tests verts |
| `flutter analyze` | aucun problème |
| `flutter test` | 7 tests verts |
| Vitest | 26 tests verts |
| `npm run build` | vert |

Ces suites ne remplacent pas un essai sur téléphone Android réel ni une campagne navigateur complète. Ces essais restent prévus dans la validation globale.

## 2. Légende de classement

| Classe | Signification |
| --- | --- |
| Fonctionne réellement (testé) | Comportement vérifié par une suite exécutée |
| Développé mais non testé sur appareil réel | Code présent, validé seulement hors téléphone ou hors navigateur de campagne |
| Simulé | Donnée, compte ou zone de démonstration, explicitement marqué |
| Reste à développer | Absent du code ou seulement prévu par contrat |

## 3. Fonctionnalités terminées

### Backend

| Fonctionnalité | Classe | Preuve |
| --- | --- | --- |
| Santé, meta, CORS dashboard | Fonctionne réellement (testé) | `HealthApiTest`, `MetaApiTest`, `CorsDashboardTest` |
| Inscription, connexion, vérification e-mail, reset, sessions | Fonctionne réellement (testé) | `AuthApiTest` |
| Rôles, permissions, isolation | Fonctionne réellement (testé) | `AuthorizationApiTest` |
| Profil, consentements, appareils, zones | Fonctionne réellement (testé) | tests d'auth et d'isolation |
| Sessions de test, jeton temporaire, résultats | Fonctionne réellement (testé) | `MeasurementSessionApiTest` |
| Zone de session figée à la création, `zone_source` | Fonctionne réellement (testé) | Phase 6 PR B |
| Diagnostic individuel R1–R10 | Fonctionne réellement (testé) | `DiagnosisApiTest`, scénarios unitaires |
| Signalements, qualification, historique, notifications in-app | Fonctionne réellement (testé) | `ReportApiTest`, `ReportConcurrencyTest` |
| Pièces jointes API | Fonctionne réellement (testé) | MIME, magic bytes, 5 Mo, 3 fichiers, téléchargement autorisé |
| Liste opérateur des tests | Fonctionne réellement (testé) | sans nom ni e-mail |
| Moteur de corrélation | Fonctionne réellement (testé) | `CorrelationEngineTest` |
| Épisodes, job, qualification d'alertes | Fonctionne réellement (testé) | `AlertCorrelationTest`, concurrence, scheduler |
| Incidents publiés en lecture | Fonctionne réellement (testé) | `GET /zones/{zone}/published-incidents` |
| Administration utilisateurs, zones, serveurs, audit | Fonctionne réellement (testé) | routes `/admin/*` |

### Serveur Go

| Fonctionnalité | Classe | Preuve |
| --- | --- | --- |
| Health public, jeton, download/upload, ping, limites | Fonctionne réellement (testé) | 18 tests Go |
| Perte de paquets déclarée indisponible | Fonctionne réellement (testé) | `TestConfigDeclaresPacketLossUnavailable` |

### Dashboard

| Fonctionnalité | Classe | Preuve |
| --- | --- | --- |
| Connexion cookie Sanctum, sans jeton dans `localStorage` | Fonctionne réellement (testé) | Vitest |
| Diagnostic en lecture seule | Fonctionne réellement (testé) | Vitest |
| File des signalements et liste des tests | Fonctionne réellement (testé) | Vitest, parcours Phase 5 |
| Liste et détail des alertes, qualification selon permission | Fonctionne réellement (testé) | 26 tests Vitest, build |

### Mobile

| Fonctionnalité | Classe | Preuve |
| --- | --- | --- |
| Connexion Bearer, stockage sécurisé du jeton | Développé mais non testé sur appareil réel | `flutter test` avec client HTTP simulé |
| Test, diagnostic, historique, signalement, notifications in-app | Développé mais non testé sur appareil réel | 7 tests widget |
| Collecte Wi-Fi sans SSID/BSSID | Développé mais non testé sur appareil réel | test widget ; Android réel non exécuté ici |

## 4. Fonctionnalités incomplètes

| Fonctionnalité | Classe | Constat |
| --- | --- | --- |
| Séparation simulé / réel pendant un épisode | Phase A réalisée, en attente de revue | `refreshEpisode()` ne réécrit plus `is_simulated` ; un changement de nature clôt l'épisode avec `source_changed` |
| Planificateur de corrélation | Fonctionne réellement (testé) mais désactivé | `CORRELATION_SCHEDULER_ENABLED=false` par défaut |
| Validation fiable de la zone | Reste à développer | la zone de profil est déclarative |
| Vue d'ensemble opérateur | Reste à développer | pas de `GET /operator/overview` |
| Supervision avancée des mesures | Reste à développer | liste opérateur minimale seulement |
| Gestion des incidents | Reste à développer | tables présentes, pas de cycle de vie API hors lecture publiée |
| Carte | Reste à développer | géométries PostGIS existent, pas d'écran |
| Sélecteur de pièces jointes Flutter | Reste à développer | API prête, mobile sans sélecteur |
| Inscription et profil mobile | Reste à développer | `AuthApi.register` existe, pas d'écran d'inscription ni de profil |
| Incidents publiés côté mobile | Reste à développer | endpoint présent, pas d'écran abonné |
| UI/UX professionnelle | Reste à développer | interfaces actuelles fonctionnelles mais minimales |
| Statistiques, assistant, prédiction | Reste à développer | Phase 8 d'origine |
| Rétention RGPD de `report_events` | Reste à développer | politique cible du prototype : 12 mois après clôture, sans modification actuelle du backend |
| Guides finaux et démonstration | Reste à développer | documentation de phase présente, guides finaux absents |

## 5. Défauts connus

1. **`AlertEpisodeService::refreshEpisode()`** recopiait `is_simulated` et `simulation_label` à chaque observation positive. Ce défaut est traité en Phase A : la nature d'un épisode est immuable. Un changement de nature clôt l'ancien épisode avec le motif `source_changed`. Un nouvel épisode `a_qualifier` n'est ouvert que si l'autre périmètre satisfait indépendamment les seuils. Si l'autre périmètre reste sous le seuil, aucun nouvel épisode n'est ouvert.
2. **Planificateur désactivé par défaut.** `CORRELATION_SCHEDULER_ENABLED=false` reste la valeur par défaut. L'évaluation manuelle `correlation:evaluate` reste possible. Aucune activation des alertes réelles n'est autorisée avant validation de la séparation simulé/réel. Cette validation comprend les tests d'idempotence, de concurrence et de non-mélange des épisodes.
3. **Zone déclarée de profil.** `zone_source=profile` n'est pas une localisation physique vérifiée. Une validation fiable est requise avant production.
4. **Perte de paquets « non disponible ».** Elle n'est jamais déduite d'HTTP/TCP.
5. **Pas de jitter réel.** Seule la variation du temps de réponse HTTP est mesurée.
6. **Sélecteur de fichiers Flutter reporté.** Le téléversement mobile n'est pas disponible.
7. **Documentation en retard.** `README.md` annonce encore la Phase 5. `docs/06` laisse la PR D « en relecture » alors que la PR #12 est fusionnée. `docs/10` dit encore qu'un analyste peut confirmer ou rejeter une alerte, alors que la Phase 6 a validé l'analyste en lecture seule.
8. **Critère Phase 7 de `docs/10` contradictoire** avec la décision validée : l'analyste reste en lecture seule sur les alertes.

## 6. Risques techniques

| Risque | Niveau | Commentaire |
| --- | --- | --- |
| Mélange simulé/réel dans un épisode | P0 | défaut `refreshEpisode` |
| Activation trop tôt du scheduler ou des alertes réelles | P0 | le scheduler doit rester désactivé tant que la séparation n'est pas testée |
| Zone déclarative prise pour une position | P0 | exclusion ou validation avant production |
| Tests mobiles uniquement simulés | P1 | campagne appareil réel obligatoire avant démonstration |
| Dashboard non responsive abouti | P1 | écrans actuels étroits, tableaux à adapter |
| Absence de pagination UI sur certaines listes | P2 | l'API alertes pagine déjà |
| Pas de sauvegarde de base | P2 | hors prototype immédiat, à documenter |

## 7. Risques fonctionnels

| Risque | Niveau | Commentaire |
| --- | --- | --- |
| Alerte lue comme incident ou coupure de fibre | P0 | les écrans doivent rester des signaux à qualifier |
| Seuils 10 / 40 % présentés comme officiels | P0 | seuils expérimentaux uniquement |
| Données de démo présentées comme mesures Moov | P0 | marquage « Simulation — données fictives » |
| Analyste autorisé à qualifier ou à transformer une alerte | P0 | lecture seule validée : ni confirmation, ni rejet, ni transformation en incident |
| Incident créé sans validation humaine | P0 | Phase B |
| Pièce jointe inaccessible depuis le mobile | P1 | API seule aujourd'hui |
| Conservation de `report_events` | P1 | politique cible de 12 mois, encore soumise à validation juridique et opérationnelle |

## 8. État de l'application mobile

L'application est une seule page d'accueil après connexion. Elle affiche l'état de l'API, lance un test, montre le diagnostic, l'historique, le signalement et les notifications in-app.

Ce qui fonctionne dans les tests widget : connexion, refus d'une réponse sans jeton, historique sans perte de paquets inventée, Wi-Fi sans SSID/BSSID, diagnostic, préremplissage du signalement.

Ce qui n'est pas testé ici : téléphone Android réel, émulateur, mesure radio réelle.

Ce qui reste à développer : inscription visible, profil, incidents publiés, sélecteur de fichiers, navigation multi-écrans, parcours de test plus lisible.

Les comptes et zones de démonstration sont simulés.

## 9. État du dashboard

Le dashboard a quatre routes : connexion, accueil, liste d'alertes, détail d'alerte. L'accueil regroupe session, diagnostic, signalements, tests et lien vers les alertes. Ce n'est pas encore une vue d'ensemble analytique.

Les alertes sont utilisables : libellés français, dates d'Abidjan, indicateurs distincts, simulation par alerte, qualification selon permission, analyste en lecture seule.

Il n'y a pas de carte, pas d'incidents, pas de graphiques, pas de filtres avancés de mesures.

L'authentification utilise les cookies Sanctum. Aucun jeton n'est stocké dans `localStorage`.

## 10. État du backend

Le monolithe Laravel expose l'API `/api/v1`. Les tables d'incidents existent depuis la Phase 2, mais aucune route de création, d'attribution ou de publication n'est implémentée, hors lecture des incidents déjà publiés.

La corrélation est déterministe. Les paramètres initiaux sont 10 abonnés, 40 %, 15 minutes, 5 minutes. Ils sont configurables et expérimentaux.

Le scheduler n'est enregistré que si `CORRELATION_SCHEDULER_ENABLED=true`. La valeur par défaut reste `false`. Aucune activation des alertes réelles n'est autorisée avant validation de la séparation simulé/réel, y compris les tests d'idempotence, de concurrence et de non-mélange des épisodes.

## 11. État du serveur Go

Le serveur de mesure reste indépendant de Laravel. Il fournit health, ping, download, upload, limites et état explicite. Les 18 tests passent. La perte de paquets est déclarée indisponible.

## 12. État de la sécurité

Déjà vérifié par tests : authentification, rôles, isolation d'abonné et de zone, CSRF dashboard, CORS local, pièces jointes, journal d'audit, limitation de débit sur l'auth et la santé.

Points encore ouverts : campagne de sécurité globale, appareil réel, mise en œuvre de la rétention, validation de zone avant production, non-exposition des identités dans les listes de supervision.

L'analyste reste strictement en lecture seule sur les alertes. Il ne peut ni confirmer, ni rejeter, ni transformer une alerte en incident. Il n'a pas `alerts.confirm` ni `alerts.reject`.

## 13. État de la documentation

Les documents 00 à 14 et les comptes rendus des phases 0 à 6 existent. Les limites connues sont écrites dans les comptes rendus, mais le README racine et `docs/06` ne reflètent pas encore la fusion de la PR #12.

Il manque encore les guides finaux demandés pour la fin du projet : installation complète à jour, guide utilisateur, guide opérateur, sécurité, démonstration, bilan global.

## 14. Plan de finalisation

Le plan respecte la stack imposée : Flutter, Laravel, PostgreSQL + PostGIS, Vue.js, serveur Go, REST. Python reste réservé à une étape ultérieure, après données suffisantes. Aucune PR ne sera fusionnée sans accord explicite.

L'ordre validé est A → B → C et D → E → F → G. Les développements des phases suivantes attendent une autorisation explicite. Aucune phase ne commence sans cette autorisation.

### Phase A — Clôture de la Phase 6

**Priorité :** P0  
**État :** réalisée dans la branche de clôture, en attente de revue. Non fusionnée.  
**Dépendances :** PR #12 fusionnée et autorisation explicite  
**Contenu :**

- corriger `refreshEpisode` pour rendre immuable la nature simulée ou réelle d'un épisode ;
- si la nature change, clore l'ancien épisode avec `source_changed` ; n'ouvrir un nouvel épisode `a_qualifier` que si l'autre périmètre satisfait indépendamment les seuils ; si l'autre périmètre reste sous le seuil, n'ouvrir aucun nouvel épisode ;
- tests simulé → réel, réel → simulé, idempotence, concurrence ;
- conserver `CORRELATION_SCHEDULER_ENABLED=false` par défaut ;
- n'autoriser aucune activation des alertes réelles avant validation de la séparation simulé/réel ;
- inclure dans cette validation les tests d'idempotence, de concurrence et de non-mélange des épisodes ;
- remettre à jour README et `docs/06`.

**Critères de validation :**

- un épisode ne mélange jamais observations simulées et réelles ;
- le scheduler reste inactif sans activation explicite ;
- les tests d'idempotence, de concurrence et de non-mélange sont verts ;
- les 4 checks GitHub sont verts ;
- aucune transformation en incident.

### Phase B — Incidents

**Priorité :** P0  
**État :** fusionnée (PR #15, merge `ae0caa80`).  
**Dépendances :** Phase A close et autorisation explicite ; alerte confirmée distincte d'un incident  
**Contenu :** transformation contrôlée d'une alerte confirmée, incident manuel selon permission, attribution, statuts, commentaires, historique, publication, clôture.

**Critères de validation :**

- aucune création automatique d'incident ;
- l'analyste ne peut ni confirmer, ni rejeter, ni transformer une alerte en incident ;
- seuls les rôles disposant explicitement des permissions nécessaires peuvent transformer une alerte confirmée en incident ;
- cycles de vie alerte et incident séparés ;
- tests d'isolation et de permissions.

### Phase C — Finalisation mobile

**Priorité :** P1  
**État :** conception en cours. Aucun code applicatif à cette étape.  
**Dépendances :** Phase B close et autorisation explicite  
**Contenu :** sélecteur de fichiers, parcours de signalement, historique, notifications, incidents publiés, profil, UI mobile plus claire. Voir [17-conception-mobile-phase-c.md](17-conception-mobile-phase-c.md).

**Critères de validation :**

- pièce jointe envoyée depuis Flutter selon les limites API ;
- aucun SSID/BSSID ;
- perte de paquets toujours « non disponible » ;
- tests widget verts, puis essai appareil réel en Phase F.

### Phase D — Dashboard opérateur

**Priorité :** P1  
**Dépendances :** Phase B close et autorisation explicite ; API d'indicateurs à créer sans inventer de valeurs  
**Contenu :** accueil analytique, supervision des mesures, diagnostics, signalements, incidents, filtres, responsive, états vides.

**Critères de validation :**

- indicateurs issus de l'API réelle ;
- état vide si aucune donnée ;
- simulation marquée ;
- variation HTTP jamais appelée jitter ;
- pas de coordonnée personnelle ;
- zone déclarée jamais présentée comme vérifiée.

### Phase E — Gouvernance des données

**Priorité :** P1  
**Dépendances :** phases C et D closes et autorisation explicite  
**Contenu :** conservation, consentements, suppression ou anonymisation, documentation d'accès.

Politique cible du prototype pour `report_events` :

- conservation pendant 12 mois après la clôture du signalement ;
- suppression ou anonymisation contrôlée à l'échéance ;
- préservation des exigences de traçabilité ;
- aucune suppression silencieuse ;
- documentation des opérations de purge.

Cette durée reste soumise à une validation juridique et opérationnelle avant toute utilisation réelle. Cette PR ne modifie ni migration, ni trigger, ni donnée, ni backend.

**Critères de validation :**

- politique de 12 mois écrite ;
- `report_events` non détruit silencieusement ;
- opérations de purge documentées ;
- droits d'accès revérifiés.

### Phase F — Validation globale

**Priorité :** P1  
**Dépendances :** Phase E close et autorisation explicite  
**Contenu :** tests backend, Go, Flutter, dashboard, API, intégration, sécurité, charge raisonnable, Android réel, navigateur, parcours complets.

**Critères de validation :**

- chaque suite réellement exécutée ;
- échecs non masqués ;
- limites restantes écrites.

### Phase G — Démonstration

**Priorité :** P2  
**Dépendances :** Phase F close et autorisation explicite  
**Contenu :** données fictives étiquetées, comptes de démo, scénario, guides, architecture, limites, procédure de lancement.

**Critères de validation :**

- aucune donnée présentée comme réelle Moov Africa ;
- scénario rejouable ;
- limites connues jointes.

## 15. Dépendances entre phases

```
PR #12 fusionnée
    → Phase A (simulé/réel, docs de clôture)
        → Phase B (incidents)
            → Phase C (mobile) et Phase D (dashboard)
                → Phase E (gouvernance)
                    → Phase F (validation)
                        → Phase G (démonstration)
```

L'ordre validé est A → B → C et D → E → F → G. Les phases C et D commencent seulement après la Phase B. Chaque phase suivante attend une autorisation explicite.

## 16. Priorités

| Priorité | Sujet |
| --- | --- |
| P0 | Séparation simulé/réel ; scheduler désactivé ; zone déclarative ; analyste lecture seule ; pas d'incident automatique ; seuils expérimentaux |
| P1 | Incidents ; dashboard opérateur ; mobile complet ; responsive ; rétention RGPD ; tests appareil et navigateur |
| P2 | Statistiques avancées ; assistant ; carte si les géométries suffisent ; guides de démonstration |

## 17. Décisions de cadrage validées

1. La Phase A commence par la correction `refreshEpisode`, avant tout incident.
2. L'analyste reste strictement en lecture seule sur les alertes. Il ne peut ni confirmer, ni rejeter, ni transformer une alerte en incident. Seuls les rôles disposant explicitement des permissions nécessaires peuvent transformer une alerte confirmée en incident.
3. La zone déclarée est acceptée pour le prototype seulement. Une validation fiable reste requise avant production.
4. La politique cible de `report_events` est une conservation de 12 mois après la clôture du signalement, avec suppression ou anonymisation contrôlée, traçabilité, aucune suppression silencieuse et documentation des purges. Cette durée reste soumise à une validation juridique et opérationnelle avant toute utilisation réelle.
5. `CORRELATION_SCHEDULER_ENABLED=false` reste la valeur par défaut. Aucune activation des alertes réelles n'est autorisée avant validation de la séparation simulé/réel, y compris les tests d'idempotence, de concurrence et de non-mélange des épisodes.
6. L'ordre validé est A → B → C et D → E → F → G. Aucune fusion sans accord explicite.
7. Les développements des phases suivantes attendent une autorisation explicite. Aucune phase de développement n'est commencée par cette PR documentaire.

## 18. Conclusion

Le socle, l'authentification, la mesure, le diagnostic, les signalements et la corrélation avec qualification humaine fonctionnent dans les suites automatisées. Le produit n'est pas encore démontrable comme dashboard opérateur complet ni comme application mobile aboutie. Le défaut bloquant avant la suite était la mutabilité de `is_simulated` dans `refreshEpisode`. La Phase A le corrige, sous réserve de revue.

Les décisions de cadrage sont validées. La Phase B et les suivantes attendent une autorisation explicite.
