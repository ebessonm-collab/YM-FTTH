# Conception des incidents — Phase B

**Statut :** conception validée par Martial, avec précision sur la publication simulée. Implémentation autorisée.  
**Base :** `main` au commit `acb12ff4c0b2a3fd40ccd34ab5f082e7a39d49d2` (fusion de la PR #14).  
**Périmètre d'exécution :** Phase B du plan `docs/15`. Les critères historiques de `docs/10` Phase 7 qui concernent les incidents sont traités ici. Le dashboard opérateur complet reste en Phase D. Flutter reste en Phase C.

Cette conception ne modifie pas le moteur de corrélation `6.1.0`, les seuils, l'admissibilité, ni le scheduler. `CORRELATION_SCHEDULER_ENABLED=false` reste la valeur par défaut. Aucune alerte réelle n'est activée.

## 1. Existant inspecté

Les tables `incidents`, `incident_alerts`, `incident_reports` et `incident_events` existent depuis la Phase 2.

`incidents` porte déjà : zone, titre, résumé, `status` par défaut `ouvert`, `origin`, `source_alert_id` unique et nullable, `is_published`, `published_at`, `is_simulated`, `assigned_to`, `created_by`.

`incident_alerts.alert_id` est unique : une alerte ne peut alimenter qu'un incident. `incident_events` n'est pas encore append-only. Il n'existe pas de table de commentaires d'incident.

La seule route incident est `GET /zones/{zone}/published-incidents`. Elle renvoie déjà `id`, `title`, `status`, `zone_id`, `published_at`, `is_simulated` et un `simulation_label` technique `donnee_synthetique_demonstration`.

`IncidentPolicy` ne couvre que `viewPublished`.

Permissions déjà cataloguées :

| Permission | Abonné | Support | Analyste | Superviseur | Admin |
| --- | --- | --- | --- | --- | --- |
| `incidents.read` | non | oui | oui | oui | oui |
| `incidents.create.manual` | non | non | non | oui | oui |
| `incidents.create.from_alert` | non | non | **oui** | **non** | oui |
| `incidents.assign` | non | non | non | oui | oui |
| `incidents.read.published.zone` | oui | non | non | non | oui |

Contradiction à trancher : `docs/04` §8.1 réserve encore la transformation à l'analyste. Les décisions ultérieures (`docs/10`, `docs/15`, Phase 6) imposent l'inverse : l'analyste ne confirme pas, ne rejette pas et ne transforme pas une alerte. Le catalogue actuel donne pourtant `incidents.create.from_alert` à l'analyste, et pas au superviseur qui peut confirmer une alerte.

Aucune route de création, d'attribution, de commentaire, de publication ou de clôture n'existe. Les tests vérifient déjà que corrélation et signalements ne créent ni incident ni ligne `incident_reports`.

## 2. Périmètre

Inclus :

- transformation contrôlée d'une alerte **confirmée** en incident ;
- création manuelle selon permission ;
- attribution ;
- statuts et transitions ;
- commentaires internes ;
- historique append-only ;
- publication et dépublication ;
- clôture ;
- rattachement manuel de signalements, sans exposer l'abonné.

Exclus :

- création automatique d'incident par le moteur, le job ou le scheduler ;
- transformation d'une alerte `a_qualifier` ou `rejetee` ;
- carte, vue d'ensemble, statistiques ;
- écrans Flutter ;
- notification push ou e-mail ;
- toute affirmation de coupure de fibre ou d'accès aux systèmes internes de Moov Africa.

Une alerte confirmée reste une alerte. L'incident est un objet distinct, avec son propre cycle de vie. Confirmer une alerte ne crée pas d'incident.

## 3. Machine d'états de l'incident

États proposés : `ouvert`, `en_cours`, `resolu`, `clos`.

| Depuis | Vers | Condition |
| --- | --- | --- |
| création | `ouvert` | transformation ou création manuelle |
| `ouvert` | `en_cours` | prise en charge |
| `en_cours` | `resolu` | résolution déclarée par un rôle autorisé |
| `resolu` | `clos` | clôture |
| `resolu` | `en_cours` | réouverture de traitement, motif obligatoire |
| `clos` | aucun | état terminal |

`clos` est terminal. Une nouvelle anomalie ouvre un nouvel incident, elle ne rouvre pas l'ancien.

La publication n'est pas un statut. Un incident `ouvert`, `en_cours` ou `resolu` peut être publié. La clôture dépublie automatiquement, pour ne pas laisser un incident clos visible comme s'il était encore d'actualité. Cette dépublication est journalisée.

Le statut de l'alerte source ne change pas lors de ces transitions. Une alerte `confirmee` reste `confirmee` si l'incident est clos.

## 4. Matrice rôles × actions

Recommandation : retirer `incidents.create.from_alert` à l'analyste, l'accorder au superviseur, et laisser l'administrateur avec toutes les permissions. L'agent support confirme une alerte mais ne crée pas d'incident, sauf décision contraire de Martial.

| Action | Abonné | Support | Analyste | Superviseur | Admin |
| --- | --- | --- | --- | --- | --- |
| Lire les incidents opérateur de sa zone | non | oui | oui | oui | toutes zones |
| Lire les incidents publiés de sa zone | oui | via `incidents.read` | via `incidents.read` | via `incidents.read` | oui |
| Confirmer ou rejeter une alerte | non | oui | **non** | oui | oui |
| Transformer une alerte confirmée | non | non | **non** | oui | oui |
| Créer un incident manuel | non | non | non | oui | oui |
| Attribuer | non | non | non | oui | oui |
| Commenter | non | oui | oui | oui | oui |
| Changer le statut, clôturer | non | non | non | oui | oui |
| Publier ou dépublier | non | non | non | oui | oui |
| Rattacher un signalement | non | non | non | oui | oui |

L'analyste reste en lecture seule sur les alertes et en lecture seule sur les incidents. Il peut commenter un incident de sa zone, sans le transformer ni le publier.

Isolation : un opérateur de zone qui demande un incident d'une autre zone reçoit `404`. L'administrateur, seul rôle avec lecture globale déjà établie pour les alertes, voit toutes les zones. Recommandation : ajouter `incidents.read.all` à l'administrateur seulement, sur le modèle de `alerts.read.all`. Aujourd'hui `incidents.read` ne distingue pas zone et global. C'est une décision à valider.

## 5. Règles simulé / réel

- Un incident issu d'une alerte simulée reprend `is_simulated=true` et le libellé `Simulation — données fictives`.
- Un incident manuel reprend `is_simulated` de la zone, ou `true` si l'auteur le déclare. Il ne peut pas être marqué réel si la zone est simulée.
- Un incident simulé n'est jamais présenté comme une observation réelle de Moov Africa.
- La nature simulée ou réelle d'un incident est immuable après création.

**Publication d'un incident simulé.** Décision validée : un incident simulé peut être publié aux abonnés, avec le libellé obligatoire `Simulation — données fictives`, uniquement dans une zone de démonstration, c'est-à-dire une zone simulée ou fictive. Un incident simulé ne doit jamais être publié dans une zone réelle. Un abonné d'une zone réelle ne voit jamais d'incident fictif. La publication hors zone de démonstration est refusée. La lecture publiée d'une zone réelle exclut aussi tout incident simulé.

Le contrat actuel renvoie `donnee_synthetique_demonstration`. Recommandation : aligner le libellé public sur `Simulation — données fictives`, déjà utilisé pour les alertes. C'est une déviation de la réponse actuelle de `GET /zones/{id}/published-incidents`, à valider.

## 6. Publication

`GET /zones/{id}/published-incidents` reste la lecture abonné. Un abonné ne voit que les incidents publiés de sa zone de profil. Une autre zone renvoie `404`.

Charge utile abonné, inchangée dans sa liste de champs sauf le libellé de simulation :

- `id`, `title`, `status`, `zone_id`, `published_at`, `is_simulated`, `simulation_label`.

Jamais : identité d'abonné, résumé interne, commentaires, assignation, identifiant d'alerte, signalements liés, preuves techniques.

Qui publie : superviseur de la zone et administrateur. La dépublication suit la même règle. Un incident non publié n'apparaît jamais dans cette liste.

## 7. Endpoints proposés

Préfixe `/api/v1`. Auth Sanctum. Réponses d'erreur au format déjà utilisé : `401`, `403`, `404`, `409`, `422`.

| Méthode | Chemin | Permission | Effet |
| --- | --- | --- | --- |
| POST | `/operator/alerts/{id}/to-incident` | `incidents.create.from_alert` | Transforme une alerte confirmée |
| POST | `/operator/incidents` | `incidents.create.manual` | Crée un incident manuel |
| GET | `/operator/incidents` | `incidents.read` | Liste paginée, zone ou global |
| GET | `/operator/incidents/{id}` | `incidents.read` | Détail opérateur |
| POST | `/operator/incidents/{id}/assign` | `incidents.assign` | Attribue à un opérateur actif de la zone |
| POST | `/operator/incidents/{id}/comments` | `incidents.comment` | Commentaire interne |
| POST | `/operator/incidents/{id}/transition` | superviseur / admin | Change le statut |
| POST | `/operator/incidents/{id}/publish` | superviseur / admin | Publie |
| POST | `/operator/incidents/{id}/unpublish` | superviseur / admin | Dépublie |
| POST | `/operator/incidents/{id}/reports` | superviseur / admin | Rattache un signalement |
| GET | `/zones/{id}/published-incidents` | déjà en place | Lecture publiée |

`docs/04` prévoit `PUT /operator/incidents/{id}` et `POST /operator/incidents/{id}/events`. Recommandation : ne pas exposer un `PUT` générique ni une écriture libre d'événements. Les transitions passent par des actions explicites, et le serveur écrit lui-même `incident_events`. Cette déviation est à valider.

### Transformation

Corps : `title` obligatoire, `summary` optionnel.

- alerte absente ou hors zone : `404` ;
- permission absente, y compris analyste : `403` ;
- alerte non `confirmee` : `422` ;
- alerte déjà transformée : `409`, avec l'identifiant de l'incident existant ;
- succès : `201`, `origin=alert`, `source_alert_id` renseigné, ligne `incident_alerts`, statut `ouvert`, non publié.

### Création manuelle

Corps : `geographic_zone_id`, `title`, `summary` optionnel. `origin=manual`, `source_alert_id` nul. Un incident manuel ne peut pas recevoir ensuite une alerte déjà liée ailleurs.

### Idempotence et concurrence

La transformation prend `pg_advisory_xact_lock` sur l'identifiant de l'alerte, puis `lockForUpdate` sur l'alerte. L'unicité de `source_alert_id` et de `incident_alerts.alert_id` reste le filet final. Deux transformations simultanées de la même alerte produisent un seul incident ; la seconde reçoit `409`.

Rejouer une publication déjà effective renvoie l'état courant sans second événement. Une transition vers le statut déjà courant renvoie `409`.

## 8. Signalements rattachés

Le rattachement est manuel, jamais automatique. Le signalement doit appartenir à la même zone que l'incident. Un signalement peut être lié à un seul incident. Recommandation : refuser le rattachement d'un signalement déjà lié, `409`.

Le détail opérateur peut lister les identifiants de signalements liés, sans nom, e-mail ni téléphone. La lecture publiée n'expose aucun signalement. Le texte libre du signalement n'est pas recopié dans l'incident.

## 9. Audit et journal

Chaque action écrit :

- une ligne `incident_events` : `incident_created`, `incident_assigned`, `incident_commented`, `incident_transitioned`, `incident_published`, `incident_unpublished`, `incident_report_linked`, `incident_closed` ;
- une entrée `AuditLogger` : `incident.created`, `incident.assigned`, `incident.commented`, `incident.transitioned`, `incident.published`, `incident.unpublished`, `incident.report_linked`.

`incident_events` devient append-only, sur le modèle de `alert_events` : trigger PostgreSQL refusant `UPDATE` et `DELETE`. Les commentaires vivent dans une table `incident_comments` à créer, distincte du journal.

Le journal ne contient ni nom, ni e-mail, ni téléphone d'abonné.

## 10. Plan de tests

- analyste : lecture autorisée, transformation `403`, confirmation et rejet toujours `403` ;
- support : confirmation possible, transformation `403` selon la matrice recommandée ;
- superviseur de zone : transformation d'une alerte confirmée de sa zone ; `404` hors zone ;
- alerte `a_qualifier` ou `rejetee` : `422`, aucun incident ;
- double transformation : `409` et un seul incident ;
- deux transformations concurrentes : un seul incident ;
- création manuelle par superviseur ; refus pour support et analyste ;
- transitions autorisées et refus des transitions interdites ;
- publication puis lecture abonné de la zone ; autre zone `404` ; non publié invisible ;
- incident simulé publié : libellé obligatoire, jamais présenté comme réel ;
- rattachement de signalement : même zone, pas d'identité dans la réponse publiée ;
- `incident_events` refuse `UPDATE` et `DELETE` ;
- le moteur, le job et les signalements ne créent toujours aucun incident ;
- non-régression des suites existantes.

## 11. Dashboard et Flutter

Recommandation : Phase B livre l'API, les permissions et les tests. Le dashboard minimal des incidents est reporté en Phase D, avec la vue opérateur. Motif : la Phase D est déjà le lot dashboard, et un écran minimal maintenant serait refait. La contrepartie est que la démonstration Phase B se fait par API et tests, pas par un écran.

Flutter reste hors périmètre. La lecture des incidents publiés côté mobile appartient à la Phase C.

## 12. Décisions validées

Martial a validé les douze recommandations, avec une précision sur la publication simulée.

1. Transformation d'une alerte confirmée : superviseur et administrateur. `incidents.create.from_alert` est retiré à l'analyste et n'est pas accordé au support.
2. `incidents.read.all` est réservé à l'administrateur.
3. Permissions ajoutées : `incidents.publish`, `incidents.transition`, `incidents.comment`, `incidents.link_report`, selon la matrice du §4.
4. États : `ouvert` → `en_cours` → `resolu` → `clos`. Retour motivé `resolu` → `en_cours`. `clos` est terminal. La publication est hors statut.
5. Un incident simulé peut être publié uniquement dans une zone de démonstration, avec le libellé `Simulation — données fictives`. Il ne peut pas être publié dans une zone réelle. Un abonné d'une zone réelle ne voit jamais d'incident fictif.
6. Le libellé public `donnee_synthetique_demonstration` est remplacé par `Simulation — données fictives`.
7. Pas de `PUT` générique ni d'écriture libre d'événements. Les actions sont dédiées. L'écart avec `docs/04` est documenté et validé.
8. La clôture dépublie automatiquement, et cette dépublication est journalisée.
9. Rattachement manuel des signalements, même zone, un signalement pour un seul incident, aucune identité dans la lecture publiée.
10. L'écran dashboard des incidents est reporté en Phase D.
11. Table `incident_comments`. L'analyste peut commenter, sans autre écriture.
12. Un incident manuel sur une zone simulée est simulé et ne peut pas être déclaré réel.

## 13. Risques

| Risque | Niveau | Réduction proposée |
| --- | --- | --- |
| Alerte transformée sans confirmation | P0 | `422` si le statut n'est pas `confirmee` ; aucune création automatique |
| Analyste encore porteur de `incidents.create.from_alert` | P0 | retirer la permission avant d'ouvrir la route |
| Incident lu comme panne ou coupure de fibre | P0 | textes : incident suivi par l'équipe, pas une confirmation de cause opérateur |
| Incident simulé publié comme réel | P0 | `is_simulated` immuable et libellé obligatoire |
| Double incident pour une même alerte | P0 | verrou, unicité, `409` |
| Fuite d'identité via signalements liés | P0 | aucun signalement dans la lecture publiée |
| Cycle de vie alerte modifié par l'incident | P1 | statuts séparés, tests de non-régression |
| `docs/04` laissé contradictoire | P1 | mettre à jour le contrat seulement après validation des décisions |
| Écran absent en Phase B | P2 | assumé si Martial valide le report en Phase D |

## 14. Suite

Les décisions du §12 sont validées. L'implémentation suit cette conception. L'écran dashboard reste en Phase D. Flutter reste en Phase C.

## 15. Corrections de revue

### Attribution

`POST /operator/incidents/{id}/assign` n'accepte qu'un utilisateur actif ayant `operator.access` et un accès à la zone de l'incident : même zone de profil, ou `incidents.read.all`. Un abonné, un compte inactif, un utilisateur inexistant ou un opérateur d'une autre zone est refusé en `422`, avec un code explicite (`assignee_not_operator`, `assignee_inactive`, `assignee_missing`, `assignee_out_of_zone`). La réponse n'expose ni nom ni e-mail. L'attribution reste journalisée dans `incident_events` et `AuditLogger`.

### Permissions sur une base existante

`php artisan migrate` seul ne mettait pas à jour les rôles : seul `RolePermissionSeeder` le faisait. La migration `2026_12_31_110000_phase_b_incident_permissions.php` corrige cela.

Procédure pour une base déjà peuplée :

```bash
cd backend
php artisan migrate --force
```

Ne pas lancer `migrate:fresh` sur une base existante. Le seeder reste la source pour une installation neuve et doit rester aligné sur cette migration.

La migration :

- crée si besoin `incidents.read.all`, `incidents.publish`, `incidents.transition`, `incidents.comment`, `incidents.link_report` ;
- retire `incidents.create.from_alert` à l'analyste ;
- accorde au superviseur, à l'administrateur, au support et à l'analyste exactement les permissions incidents de la matrice validée ;
- est idempotente.

`down()` restaure l'état antérieur des rôles, y compris `incidents.create.from_alert` pour l'analyste. Ce droit violait déjà les décisions Phase 6, mais c'était l'état réel avant Phase B. Le retirer dans `down()` ne serait plus un retour à l'état antérieur. Après un rollback, il faut rejouer cette migration avant d'exposer à nouveau la transformation d'alerte.
