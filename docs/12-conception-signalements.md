# Conception des signalements — Phase 5

**Statut :** conception validée par Martial le 30 décembre 2026, avec les quatre précisions de relecture de la PR #7. Aucun code métier de la Phase 5 n'est écrit dans cette étape.  
**Base :** `main` au commit `0dfe75d8` (PR #6 fusionnée, ruleset diagnostic `2026-12-30-r3`).  
**Références :** [dossier de lancement](00-dossier-de-lancement.md) modules 6 et 7, rôles agent support, parcours étapes 7 à 15 ; [contrats API](04-contrats-api.md) ; [décisions Phase 4](comptes-rendus/phase-4.md).

Ce document fixe le périmètre, le modèle, le cycle de vie et les contrats. Il ne crée ni migration, ni contrôleur, ni écran. Aucune donnée réelle de Moov Africa n'est inventée. Un signalement reste une déclaration d'abonné, jamais une panne confirmée.

## 0. Garde-fous conservés

Validés et non négociables :

- aucun usage de `incident_reports` en Phase 5 ;
- aucun signalement ne crée automatiquement une alerte ou un incident ;
- aucune confirmation de panne physique, y compris une coupure de fibre ;
- aucun accès interzone non autorisé ;
- aucun nom ni e-mail exposé dans la liste opérateur des tests ;
- aucun réentraînement automatique à partir des feedbacks.

## 1. Périmètre

### 1.1. Dans la Phase 5

- création d'un signalement par l'abonné, manuelle ou depuis un diagnostic ;
- qualification et changement de statut par les rôles autorisés ;
- suivi, commentaires, historique append-only ;
- pièces jointes facultatives, avec contrôle d'accès à chaque téléchargement ;
- notifications in-app de confirmation et d'évolution ;
- `POST /api/v1/tests/{id}/feedback` ;
- liste opérateur des tests, isolée par zone ;
- file des signalements non affectés, réservée aux rôles globaux.

Livrable : cycle de vie d'un signalement fonctionnel, testé.

### 1.2. Hors périmètre

- Phase 6 : corrélation collective, alertes, comptage d'abonnés distincts.
- Phase 7 : vue générale, carte, incidents, transformation alerte → incident.
- Phase 8 : assistant, prédiction, réentraînement.
- Push FCM et e-mail de notification.
- Création manuelle d'incident et transformation d'alerte : Phase 7.

Parcours de démonstration : les étapes 7 et 15 appartiennent à la Phase 5. Les étapes 8 à 14 restent en Phases 6 et 7.

## 2. Modèle de données

Les tables `user_reports`, `report_comments`, `report_attachments`, `diagnosis_feedback` et `notifications` existent déjà. La Phase 5 les complète sans casser l'existant.

### 2.1. `user_reports` — colonnes à ajouter

| Colonne | Rôle |
| --- | --- |
| `diagnosis_run_id` | lien facultatif vers le diagnostic associé |
| `priority` | `basse`, `normale`, `haute` ; défaut `normale` |
| `qualified_category` | catégorie retenue par le support |
| `subscriber_status_label` | libellé visible par l'abonné |
| `qualified_at` | première qualification |
| `closed_at` | clôture |
| `diagnosis_snapshot` | JSON figé du diagnostic au moment de la création |
| `zone_assignment` | `affecte` ou `non_affecte` |

`geographic_zone_id` reste nullable. `zone_assignment=non_affecte` exige `geographic_zone_id` nul. `zone_assignment=affecte` exige une zone existante.

Colonnes déjà présentes : `user_id`, `test_session_id`, `geographic_zone_id`, `category`, `description`, `status`, `is_simulated`, `softDeletes`.

### 2.2. Affectation de zone

Règle unique, sans zone arbitraire :

1. si le signalement est lié à une session dont `geographic_zone_id` désigne une zone existante, cette zone est retenue ;
2. sinon, si le profil de l'abonné a une `geographic_zone_id` qui désigne une zone existante, cette zone est retenue ;
3. sinon, `geographic_zone_id=null` et `zone_assignment=non_affecte`.

Une zone de profil absente, orpheline ou inconnue n'est jamais remplacée par une zone par défaut.

### 2.3. Historique append-only — `report_events`

Nouvelle table :

- `id`, `user_report_id`, `actor_user_id` nullable ;
- `event_type` : `created`, `status_changed`, `qualified`, `comment_added`, `attachment_added`, `info_requested`, `zone_assigned` ;
- `from_status`, `to_status` ;
- `payload` JSON minimal, sans secret ;
- `created_at` seulement.

Garanties prévues à l'implémentation :

- aucune route HTTP de modification ou de suppression ;
- le modèle Eloquent refuse `update` et `delete` ;
- un trigger PostgreSQL `BEFORE UPDATE OR DELETE` lève une exception ;
- `user_report_id` référence `user_reports` en `RESTRICT`, jamais `ON DELETE CASCADE` ;
- `actor_user_id` en `ON DELETE SET NULL` si un compte est un jour supprimé physiquement.

### 2.4. Suppression de compte — point d'attention

La Phase 2 utilise déjà `softDeletes` sur `users` et `user_reports`. Une suppression logique ne doit pas effacer `report_events`.

Solution proposée :

- la suppression de compte reste logique ;
- les signalements du compte restent en base, masqués des listes ordinaires ;
- l'historique append-only est conservé ;
- une suppression physique ultérieure, si elle est un jour autorisée, ne doit pas cascader sur `report_events`.

Point d'attention RGPD : les durées de conservation restent à valider avant la Phase 9. Cette conception ne détruit pas silencieusement l'historique.

### 2.5. `incident_reports`

La table existe. Elle n'est pas utilisée en Phase 5.

### 2.6. Pièces jointes

Validé : 5 Mo maximum **par fichier**, 3 fichiers maximum par signalement.

Contrôles serveur obligatoires :

- taille réelle du flux, pas seulement l'en-tête déclaré ;
- type MIME réel détecté côté serveur ;
- signature du fichier (magic bytes) : JPEG `FF D8 FF`, PNG `89 50 4E 47 0D 0A 1A 0A`, PDF `%PDF-` ;
- le type déclaré, l'extension et le nom client sont ignorés ;
- un PDF renommé en `.jpg`, ou l'inverse, est refusé `422` ;
- nom de stockage généré côté serveur : UUID, sans le nom d'origine dans le chemin ;
- le nom d'origine peut être conservé comme métadonnée, jamais comme chemin ;
- disque privé hors `public/` et hors racine web ;
- aucun lien public permanent ;
- pas d'URL signée, sauf besoin ultérieur explicitement justifié. Le téléchargement passe uniquement par un endpoint authentifié qui revérifie, à chaque requête, le titulaire ou le droit de zone / global.

### 2.7. Migrations prévues, dans la PR d'implémentation seulement

1. colonnes ajoutées à `user_reports`, dont `zone_assignment` ;
2. table `report_events` avec trigger append-only et `RESTRICT` ;
3. index unique partiel anti-doublon ;
4. index unique `diagnosis_feedback(diagnosis_run_id, user_id)` ;
5. colonnes de pièces jointes : `stored_name`, `detected_mime`, `sha256` si utile.

Aucune suppression de colonne existante. Cette PR de conception ne crée aucune migration.

## 3. Cycle de vie

Statuts : `nouveau`, `en_attente_de_qualification`, `en_cours_analyse`, `en_investigation`, `resolu`, `rejete`, `cloture`.

Statuts ouverts pour l'anti-doublon : `nouveau`, `en_attente_de_qualification`, `en_cours_analyse`, `en_investigation`.  
Statuts fermés : `resolu`, `rejete`, `cloture`.

### 3.1. Transitions autorisées

| Depuis | Vers | Qui |
| --- | --- | --- |
| création | `nouveau` | abonné titulaire |
| `nouveau` | `en_attente_de_qualification` | système, juste après création |
| `en_attente_de_qualification` | `en_cours_analyse` | agent support, superviseur, administrateur |
| `en_cours_analyse` | `en_investigation` | agent support, superviseur, administrateur |
| `en_cours_analyse` | `resolu` ou `rejete` | agent support, superviseur, administrateur |
| `en_investigation` | `resolu` ou `rejete` | agent support, superviseur, administrateur |
| `resolu` ou `rejete` | `cloture` | agent support, superviseur, administrateur |
| `resolu` | `en_cours_analyse` | abonné titulaire, une seule réouverture, sous 7 jours |

L'analyste lit les signalements de sa zone. Il ne qualifie pas.

Toute transition et son événement sont écrits dans la même transaction. Un statut hors machine renvoie `422`. Un rôle non autorisé renvoie `403`. Hors périmètre : `404`.

### 3.2. Atomicité

Pour toute transition :

1. ouvrir une transaction ;
2. `SELECT ... FOR UPDATE` sur la ligne `user_reports` ;
3. vérifier le statut courant et le droit ;
4. mettre à jour le statut ;
5. insérer l'événement `report_events` ;
6. valider. Si l'insertion de l'événement échoue, toute la transaction est annulée.

### 3.3. Horodatage

- `created_at` à la création ;
- `qualified_at` à la première entrée en `en_cours_analyse` ;
- `closed_at` à `cloture` ;
- les événements ne sont jamais réécrits.

`resolu` signifie « traitement du signalement terminé côté prototype ». Ce n'est pas une panne opérateur confirmée.

## 4. Qualification

### 4.1. Catégories déclarées

`debit_faible`, `latence`, `wifi`, `coupures_ressenties`, `autre`.

`coupures_ressenties` décrit le ressenti. Le libellé visible ne dit jamais « fibre coupée ».

### 4.2. Ce que l'agent peut modifier

- `qualified_category`, `priority`, statut, commentaire interne, demande d'information.

L'agent ne peut pas réécrire la description d'origine, créer un incident, ni présenter le diagnostic comme une confirmation.

### 4.3. Certitude

Texte obligatoire : « Déclaration de l'abonné. Ce n'est pas une panne confirmée de Moov Africa. »

## 5. Création

### 5.1. Depuis un diagnostic

La session doit appartenir à l'abonné et être `completed`. Le diagnostic est copié dans `diagnosis_snapshot`. La catégorie peut être préremplie, sans imposer une cause.

| `conclusion_code` | Catégorie proposée |
| --- | --- |
| `degradation_probable_wifi` | `wifi` |
| `degradation_probable_connexion` | `debit_faible` |
| `latence_anormale` | `latence` |
| autres | `autre` |

### 5.2. Création manuelle et zone manquante

Catégorie et description obligatoires. La zone suit le § 2.2. Si aucune zone valide n'existe, le signalement est créé `non_affecte`. L'abonné voit : « Votre signalement est enregistré. Il n'est pas encore rattaché à une zone. L'équipe habilitée pourra l'affecter. »

### 5.3. Signalements non affectés

- visibles seulement avec `reports.read.all` ;
- file dédiée `GET /operator/reports?zone_assignment=non_affecte` ;
- un opérateur de zone ne les voit pas (`404` sur le détail) ;
- affectation manuelle par un rôle global (`reports.read.all`), aujourd'hui l'administrateur ; un superviseur ne l'obtient que s'il reçoit explicitement cette permission ;
- l'affectation écrit `zone_assigned` dans `report_events`, avec l'acteur et la zone choisie ;
- l'abonné est informé que le signalement a été rattaché à une zone, sans exposer de donnée d'un autre abonné.

### 5.4. Anti-doublon transactionnel

Une vérification applicative préalable ne suffit pas.

Index unique partiel PostgreSQL prévu :

```sql
CREATE UNIQUE INDEX user_reports_one_open_per_session
ON user_reports (user_id, test_session_id)
WHERE test_session_id IS NOT NULL
  AND deleted_at IS NULL
  AND status IN (
    'nouveau',
    'en_attente_de_qualification',
    'en_cours_analyse',
    'en_investigation'
  );
```

Création dans une transaction. Si PostgreSQL renvoie `SQLSTATE 23505`, l'API répond `409` avec l'identifiant du signalement ouvert existant.

Réouverture d'un `resolu` : le statut redevient ouvert. Si un autre signalement ouvert existe déjà pour le même couple abonné/session, l'index unique refuse la réouverture et l'API répond `409`. Un `resolu` n'empêche pas, à lui seul, un nouveau signalement ultérieur sur la même session, car il n'est plus ouvert.

Sans `test_session_id`, pas d'unicité de session : seule la limitation de fréquence s'applique.

### 5.5. Anti-abus et consentements

- `POST /reports` : 5 créations par heure et par compte ;
- commentaires : 20 par heure et par compte ;
- `terms` exigé ;
- le diagnostic associé n'est joint que s'il appartient à l'abonné.

## 6. Suivi, historique, écrans, notifications

### 6.1. Flutter

Liste, création, détail, commentaires publics, historique visible, message honnête si `non_affecte`.

Le sélecteur de pièces jointes côté Flutter est explicitement différé à la Phase 8. L'application mobile ne présente pas le téléversement de pièces jointes comme disponible. L'API Laravel des pièces jointes reste livrée et testée en Phase 5.

### 6.2. Dashboard Vue

File de zone, file des non affectés pour le rôle global, détail, qualification, liste des tests de la zone.

### 6.3. Notifications

In-app uniquement. Confirmation, changement de statut, demande d'information, commentaire public, affectation de zone. Pas de push, pas d'e-mail.

## 7. Retour sur diagnostic

`POST /api/v1/tests/{id}/feedback` : `rating` parmi `utile`, `partiel`, `pas_utile`. Un seul retour par diagnostic, non modifiable, `409` sinon. Aucun réentraînement, aucun ajustement automatique des seuils.

## 8. Liste opérateur des tests

`GET /api/v1/operator/tests` : pagination, filtres, isolation de zone, `diagnosis.read.all` pour tout voir. Données : identifiant de session, zone, horodatage, statut, conclusion, confiance, perte `non disponible`. Aucun nom, aucun e-mail, aucune adresse.

## 9. Contrats API

Toutes les routes exigent Sanctum, compte actif et e-mail vérifié.

| Méthode | Chemin | Permission | Notes |
| --- | --- | --- | --- |
| POST | `/reports` | `reports.create.self` | création transactionnelle |
| GET | `/reports` | lecture self / zone / all | liste isolée |
| GET | `/reports/{id}` | idem | `404` hors périmètre |
| POST | `/reports/{id}/comments` | titulaire ou support de zone | interne jamais renvoyé à l'abonné |
| POST | `/reports/{id}/attachments` | titulaire | contrôles MIME et signature |
| GET | `/reports/{id}/attachments/{attachment}` | titulaire ou droit de zone/global | revérifié à chaque téléchargement |
| GET | `/operator/reports` | `reports.read.zone` ou `reports.read.all` | file de zone ou non affectés |
| PATCH | `/operator/reports/{id}` | `reports.qualify` + zone | qualification et statut |
| POST | `/operator/reports/{id}/assign-zone` | `reports.read.all` | affectation tracée |
| GET | `/operator/tests` | `tests.read.zone` ou `diagnosis.read.all` | sans nom ni e-mail |
| POST | `/tests/{id}/feedback` | titulaire | un seul retour |
| GET | `/tests/{id}/feedback` | titulaire | relecture |
| GET | `/notifications` | authentifié | in-app |
| POST | `/notifications/{id}/read` | titulaire | |

Codes : `401`, `403`, `404`, `409`, `422`, `429`.

### 9.1. Matrice de permissions

| Action | Abonné | Support | Analyste | Superviseur | Admin |
| --- | --- | --- | --- | --- | --- |
| Créer son signalement | oui | non | non | non | non |
| Lire ses signalements | oui | — | — | — | — |
| Lire les signalements de sa zone | non | oui | oui | oui | toutes zones |
| Voir les non affectés | non | non | non | non, sauf `reports.read.all` | oui |
| Qualifier / changer le statut | non | oui, sa zone | non | oui, sa zone | oui |
| Affecter une zone | non | non | non | non, sauf `reports.read.all` | oui |
| Commentaire interne | non | oui | non | oui | oui |
| Liste opérateur des tests | non | sa zone | sa zone | sa zone | toutes zones |
| Feedback diagnostic | le sien | non | non | non | non |

`reports.read.any` sera remplacé par `reports.read.zone` et `reports.read.all`.

## 10. Plan de tests

- création manuelle et depuis un diagnostic ;
- préremplissage sans panne confirmée ;
- doublon ouvert → `409` ;
- deux créations simultanées sur la même session → une `201`, une `409` ;
- réouverture alors qu'un autre signalement ouvert existe → `409` ;
- limitation de fréquence → `429` ;
- autre abonné → `404` ;
- opérateur zone A → signalement ou test de zone B → `404` ;
- opérateur de zone → signalement `non_affecte` → `404` ;
- rôle global → file des non affectés autorisée ;
- transition interdite → `422` ;
- qualification par un analyste → `403` ;
- commentaire interne invisible pour l'abonné ;
- faux PDF renommé en image → `422` ;
- fichier de plus de 5 Mo → `422` ;
- pièce jointe d'un autre abonné → `404` ;
- pièce jointe zone B pour un opérateur de zone A → `404` ;
- `UPDATE` ou `DELETE` SQL direct sur `report_events` rejeté ;
- échec d'insertion d'événement → rollback de la transition ;
- feedback : second envoi `409`, autre abonné `404` ;
- aucun signalement ne crée d'alerte ni d'incident ;
- liste opérateur sans nom ni e-mail.

Ces tests seront écrits dans la PR d'implémentation, pas dans cette PR de conception.

## 11. Décisions validées par Martial

Les 14 décisions suivantes sont validées :

1. Périmètre Phase 5 : signalements, feedback, liste opérateur des tests, notifications in-app. Pas de corrélation, pas d'incident automatique.
2. `incident_reports` n'est pas alimenté en Phase 5.
3. Pièces jointes livrées : JPEG/PNG/PDF, 5 Mo par fichier, 3 fichiers.
4. Machine à états : les 7 statuts du dossier, transitions du § 3.1.
5. Qualification : support, superviseur, administrateur. L'analyste lit seulement.
6. Réouverture : une fois, sous 7 jours, de `resolu` vers `en_cours_analyse`.
7. Catégories : les 5 du § 4.1, sans « fibre coupée ».
8. Anti-doublon : un signalement ouvert par couple abonné/session, garanti par index unique partiel.
9. Fréquence : 5 créations par heure et par compte.
10. Notifications : in-app seulement.
11. Feedback : un retour par diagnostic, non modifiable, 3 notes, aucun réentraînement.
12. Liste opérateur des tests : isolation de zone, pagination, sans nom ni e-mail.
13. Permissions : `reports.read.zone` et `reports.read.all`.
14. Identité côté opérateur : pas de nom ni d'e-mail.

Précisions de relecture également validées comme exigences de conception :

- pièces jointes : MIME réel, magic bytes, nom serveur, disque privé, contrôle à chaque téléchargement ;
- anti-doublon PostgreSQL, `23505` → `409` ;
- `report_events` append-only, trigger, transaction et `FOR UPDATE` ;
- zone manquante : `non_affecte`, jamais de zone arbitraire.

Le développement commencera dans une PR séparée, après fusion de cette conception.
