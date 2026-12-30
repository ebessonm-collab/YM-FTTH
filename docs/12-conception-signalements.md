# Conception des signalements — Phase 5

**Statut :** proposition de conception. Aucun code métier de la Phase 5 n'est écrit dans cette étape.  
**Base :** `main` au commit `0dfe75d8` (PR #6 fusionnée, ruleset diagnostic `2026-12-30-r3`).  
**Références :** [dossier de lancement](00-dossier-de-lancement.md) modules 6 et 7, rôles agent support, parcours étapes 7 à 15 ; [contrats API](04-contrats-api.md) ; [décisions Phase 4](comptes-rendus/phase-4.md).

Ce document fixe le périmètre, le modèle, le cycle de vie, les contrats et les décisions à valider. Il ne crée ni migration, ni contrôleur, ni écran. Aucune donnée réelle de Moov Africa n'est inventée. Un signalement reste une déclaration d'abonné, jamais une panne confirmée.

## 1. Périmètre

### 1.1. Dans la Phase 5

- création d'un signalement par l'abonné, manuelle ou depuis un diagnostic ;
- qualification et changement de statut par les rôles autorisés ;
- suivi, commentaires, historique non modifiable ;
- pièces jointes facultatives, avec contrôle d'accès ;
- notifications in-app de confirmation et d'évolution ;
- `POST /api/v1/tests/{id}/feedback` ;
- liste opérateur des tests, isolée par zone.

Livrable : cycle de vie d'un signalement fonctionnel, testé.

### 1.2. Hors périmètre

- Phase 6 : corrélation collective, alertes, comptage d'abonnés distincts. Un signalement ne crée pas d'alerte ni d'incident collectif.
- Phase 7 : vue générale, carte, incidents, transformation alerte → incident. `incident_reports` n'est pas alimenté en Phase 5.
- Phase 8 : assistant, prédiction, réentraînement.
- Push FCM et e-mail de notification : hors Phase 5. Décision A10 déjà retenue : in-app d'abord.
- Création manuelle d'incident et transformation d'alerte : contrats déjà validés, implémentation Phase 7.

Parcours de démonstration : les étapes 7 et 15 (créer un signalement, voir son évolution) appartiennent à la Phase 5. Les étapes 8 à 14 restent en Phases 6 et 7.

## 2. Modèle de données

Les tables `user_reports`, `report_comments`, `report_attachments`, `diagnosis_feedback` et `notifications` existent déjà. La Phase 5 les complète sans casser l'existant.

### 2.1. `user_reports` — colonnes à ajouter

| Colonne | Rôle |
| --- | --- |
| `diagnosis_run_id` | lien facultatif vers le diagnostic associé |
| `priority` | `basse`, `normale`, `haute` ; défaut `normale` ; posée à la qualification |
| `qualified_category` | catégorie retenue par le support, distincte de la catégorie déclarée |
| `subscriber_status_label` | libellé visible par l'abonné, dérivé du statut |
| `qualified_at` | horodatage de première qualification |
| `closed_at` | horodatage de clôture |
| `diagnosis_snapshot` | JSON figé du diagnostic au moment de la création, si associé |

Colonnes déjà présentes et conservées : `user_id`, `test_session_id`, `geographic_zone_id`, `category`, `description`, `status`, `is_simulated`, `softDeletes`.

La zone vient de la session de test si elle existe, sinon de la zone choisie du profil. Pas d'adresse exacte.

### 2.2. Historique non modifiable — `report_events`

Nouvelle table :

- `id`, `user_report_id`, `actor_user_id` nullable ;
- `event_type` : `created`, `status_changed`, `qualified`, `comment_added`, `attachment_added`, `info_requested` ;
- `from_status`, `to_status` ;
- `payload` JSON minimal, sans secret ;
- `created_at` seulement. Pas de `updated_at` métier. Aucune route de modification ni de suppression.

### 2.3. `incident_reports`

La table existe. Elle n'est pas utilisée en Phase 5. Relier un signalement à un incident collectif sans validation humaine violerait la règle « aucun incident déclaré confirmé sans validation ». Le lien attend la Phase 7, après qualification humaine.

### 2.4. Pièces jointes

Recommandation : les autoriser en Phase 5, car le dossier les prévoit.

- types : `image/jpeg`, `image/png`, `application/pdf` ;
- taille max proposée : 5 Mo ;
- 3 pièces par signalement ;
- stockage hors racine web, disque `local` ;
- pas d'analyse automatique du contenu ;
- accès : titulaire, ou rôle support autorisé de la même zone.

### 2.5. Migrations prévues, après validation seulement

1. colonnes ajoutées à `user_reports` ;
2. table `report_events` ;
3. index `diagnosis_feedback(diagnosis_run_id, user_id)` unique ;
4. index utiles sur `user_reports(geographic_zone_id, status, created_at)`.

Aucune suppression de colonne existante.

## 3. Cycle de vie

Statuts du dossier, inchangés :

`nouveau` → `en_attente_de_qualification` → `en_cours_analyse` → `en_investigation` → `resolu` | `rejete` → `cloture`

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

L'analyste lit les signalements de sa zone. Il ne qualifie pas et ne change pas le statut, sauf décision contraire de Martial.

Toute transition écrit un `report_events`. Un statut hors machine renvoie `422`. Un rôle non autorisé renvoie `403`. Une ressource hors périmètre renvoie `404`.

### 3.2. Horodatage

- `created_at` à la création ;
- `qualified_at` à la première entrée en `en_cours_analyse` ;
- `closed_at` à `cloture` ;
- les événements ne sont jamais réécrits.

`resolu` signifie « traitement du signalement terminé côté prototype ». Ce n'est pas la confirmation d'une panne opérateur.

## 4. Qualification

### 4.1. Catégories déclarées

`debit_faible`, `latence`, `wifi`, `coupures_ressenties`, `autre`.

`coupures_ressenties` décrit le ressenti de l'abonné. Le libellé visible ne dit jamais « fibre coupée ».

### 4.2. Ce que l'agent peut modifier

- `qualified_category` ;
- `priority` ;
- statut, selon la machine ;
- commentaire interne ;
- demande d'information visible par l'abonné.

L'agent ne peut pas :

- réécrire la description d'origine ;
- transformer le signalement en incident ;
- présenter le diagnostic associé comme une confirmation ;
- changer le titulaire.

### 4.3. Certitude

Le signalement affiche toujours : « Déclaration de l'abonné. Ce n'est pas une panne confirmée de Moov Africa. »  
Si un diagnostic est joint, ses hypothèses et limites restent visibles comme hypothèses.

## 5. Création

### 5.1. Depuis un diagnostic

`POST /reports` avec `test_session_id` :

- la session doit appartenir à l'abonné et être `completed` ;
- le diagnostic, s'il existe, est copié dans `diagnosis_snapshot` ;
- la catégorie peut être préremplie depuis `conclusion_code`, sans imposer une cause ;
- le préremplissage n'écrit pas « panne détectée ».

Correspondance proposée, modifiable par l'abonné :

| `conclusion_code` | Catégorie proposée |
| --- | --- |
| `degradation_probable_wifi` | `wifi` |
| `degradation_probable_connexion` | `debit_faible` |
| `latence_anormale` | `latence` |
| `resultat_insuffisant`, `connexion_satisfaisante`, serveur | `autre` |

### 5.2. Création manuelle

Sans test : catégorie + description obligatoires. Zone = zone du profil.

### 5.3. Anti-doublon et anti-abus

- un seul signalement ouvert (`nouveau` à `en_investigation`) par couple abonné + `test_session_id` ; un second renvoie `409` et l'identifiant existant ;
- sans session : pas de doublon automatique, seulement la limitation de fréquence ;
- `POST /reports` limité à 5 créations par heure et par compte ;
- commentaires limités à 20 par heure et par compte.

### 5.4. Consentements

- `terms` déjà exigé pour les routes métier ;
- pièce jointe : consentement `measurements` non requis, mais le fichier ne doit contenir ni SSID ni BSSID collecté par l'app ;
- le diagnostic associé n'est joint que s'il appartient à l'abonné.

## 6. Suivi, historique, écrans, notifications

### 6.1. Flutter

- liste de mes signalements ;
- création manuelle ou depuis le résultat de diagnostic ;
- détail : statut, description, commentaires publics, historique visible, diagnostic associé avec disclaimer ;
- ajout d'un commentaire public ;
- ajout d'une pièce jointe si la décision est validée.

### 6.2. Dashboard Vue

- file des signalements de la zone de l'opérateur ;
- détail : déclaration, diagnostic, commentaires internes, historique ;
- actions de qualification et de statut selon le rôle ;
- liste des tests de la zone, lecture seule.

L'administrateur voit toutes les zones.

### 6.3. Notifications

In-app uniquement, table `notifications` déjà présente.

Événements Phase 5 :

- confirmation de création ;
- changement de statut ;
- demande d'information ;
- nouveau commentaire public du support.

Pas de push, pas d'e-mail. Les notifications d'incident collectif restent en Phases 6 et 7. En démonstration, une notification porte `is_simulated` si le signalement est un jeu de démo. Un signalement créé par un compte `demo` n'est pas une déclaration réelle d'abonné Moov.

## 7. Retour sur diagnostic

`POST /api/v1/tests/{id}/feedback`

```json
{
  "rating": "utile",
  "comment": "Le conseil Wi-Fi était clair."
}
```

Règles proposées :

- réservé à l'abonné titulaire de la session ;
- diagnostic déjà produit ;
- `rating` : `utile`, `partiel`, `pas_utile` ;
- un seul retour par diagnostic ; une seconde tentative renvoie `409` ;
- non modifiable ensuite, pour garder une trace stable ;
- `GET /tests/{id}/feedback` pour relire son propre retour ;
- aucun réentraînement, aucun ajustement automatique des seuils.

Le retour sert plus tard à l'évaluation humaine. Il ne change pas le diagnostic déjà persisté.

## 8. Liste opérateur des tests

`GET /api/v1/operator/tests`

- pagination `page`, `per_page` max 50 ;
- filtres : `zone_id`, `from`, `to`, `conclusion_code`, `diagnostic_status` ;
- support, analyste, superviseur : uniquement leur zone de profil ; une autre zone demandée renvoie `404` ;
- `diagnosis.read.all` : toutes les zones ;
- données exposées : identifiant de session, zone, horodatage, statut de session, conclusion, confiance, `packet_loss_label=non disponible` ;
- pas d'e-mail, pas de nom, pas d'adresse. Identifiant technique d'abonné seulement si Martial le demande.

Cette liste ne remplace pas la vue générale Phase 7.

## 9. Contrats API proposés

Toutes les routes ci-dessous exigent Sanctum, compte actif et e-mail vérifié.

| Méthode | Chemin | Permission | Notes |
| --- | --- | --- | --- |
| POST | `/reports` | `reports.create.self` | création, limité |
| GET | `/reports` | `reports.read.self` ou lecture zone/globale | liste isolée |
| GET | `/reports/{id}` | idem | `404` hors périmètre |
| POST | `/reports/{id}/comments` | titulaire ou support de zone | `is_internal` réservé au support |
| POST | `/reports/{id}/attachments` | titulaire | si pièces jointes retenues |
| GET | `/reports/{id}/attachments/{attachment}` | déjà cadré | `404` hors périmètre |
| GET | `/operator/reports` | `reports.read.zone` ou `reports.read.all` | file support |
| PATCH | `/operator/reports/{id}` | `reports.qualify` + zone | qualification et statut |
| GET | `/operator/tests` | `tests.read.zone` ou `diagnosis.read.all` | liste opérateur |
| POST | `/tests/{id}/feedback` | titulaire | retour diagnostic |
| GET | `/tests/{id}/feedback` | titulaire | relecture |
| GET | `/notifications` | authentifié | in-app |
| POST | `/notifications/{id}/read` | titulaire | |

Codes : `401`, `403`, `404`, `409`, `422`, `429`.

### 9.1. Matrice de permissions proposée

| Action | Abonné | Support | Analyste | Superviseur | Admin |
| --- | --- | --- | --- | --- | --- |
| Créer son signalement | oui | non | non | non | non |
| Lire ses signalements | oui | — | — | — | — |
| Lire les signalements de sa zone | non | oui | oui | oui | toutes zones |
| Qualifier / changer le statut | non | oui, sa zone | non | oui, sa zone | oui |
| Commentaire interne | non | oui | non | oui | oui |
| Liste opérateur des tests | non | sa zone | sa zone | sa zone | toutes zones |
| Feedback diagnostic | le sien | non | non | non | non |

`reports.read.any` actuel ouvre tous les signalements sans filtre de zone. La Phase 5 doit le remplacer par `reports.read.zone` et `reports.read.all`, sur le modèle de la Phase 4.

## 10. Plan de tests

- création manuelle et depuis un diagnostic ;
- préremplissage sans libellé de panne confirmée ;
- doublon ouvert sur la même session → `409` ;
- limitation de fréquence → `429` ;
- autre abonné → `404` ;
- opérateur zone A → signalement ou test de zone B → `404` ;
- rôle global → autorisé ;
- transition interdite → `422` ;
- qualification par un analyste → `403` ;
- commentaire interne invisible pour l'abonné ;
- pièce jointe d'un autre abonné → `404` ;
- feedback : création, second envoi `409`, autre abonné `404` ;
- notification in-app créée, sans canal push ;
- aucun signalement ne crée d'alerte ni d'incident ;
- Flutter : parcours création et suivi ;
- dashboard : file de zone et liste des tests.

Aucun de ces tests n'est écrit dans cette étape de conception.

## 11. Ambiguïtés, risques, décisions à valider

### 11.1. Ambiguïtés

1. L'analyste doit-il seulement lire, ou aussi qualifier ?
2. L'abonné peut-il rouvrir un signalement `resolu` ?
3. Les pièces jointes sont-elles livrées en Phase 5 ou plus tard ?
4. `reports.read.any` actuel n'isole pas les zones.
5. Faut-il exposer un identifiant technique d'abonné dans la liste opérateur des tests ?

### 11.2. Risques

- un signalement présenté comme panne confirmée ;
- fuite inter-abonnés ou interzones ;
- pièce jointe trop lourde ou hors type ;
- notification laissant croire à une intégration Moov ;
- glissement vers la corrélation Phase 6.

### 11.3. Décisions numérotées

1. **Périmètre Phase 5** — Recommandation : cycle de vie du signalement, feedback, liste opérateur des tests, notifications in-app. Pas de corrélation, pas d'incident automatique.
2. **`incident_reports`** — Recommandation : ne pas l'alimenter en Phase 5.
3. **Pièces jointes** — Recommandation : les livrer, limitées à JPEG/PNG/PDF, 5 Mo, 3 fichiers.
4. **Machine à états** — Recommandation : reprendre les 7 statuts du dossier, avec les transitions du § 3.1.
5. **Qui qualifie** — Recommandation : support, superviseur, administrateur. L'analyste lit seulement.
6. **Réouverture par l'abonné** — Recommandation : une réouverture de `resolu` vers `en_cours_analyse`, sous 7 jours.
7. **Catégories** — Recommandation : les 5 catégories du § 4.1, dont `coupures_ressenties` sans jamais écrire « fibre coupée ».
8. **Anti-doublon** — Recommandation : un signalement ouvert par session de test, `409` sinon.
9. **Limitation de fréquence** — Recommandation : 5 créations par heure et par compte.
10. **Notifications** — Recommandation : in-app seulement, clairement distinctes d'un canal opérateur.
11. **Feedback** — Recommandation : un retour par diagnostic, non modifiable, `rating` à 3 valeurs, aucun réentraînement.
12. **Liste opérateur des tests** — Recommandation : isolation de zone, pagination, sans nom ni e-mail.
13. **Permissions de lecture** — Recommandation : remplacer `reports.read.any` par `reports.read.zone` et `reports.read.all`.
14. **Identifiant d'abonné côté opérateur** — Recommandation : ne pas exposer le nom ni l'e-mail ; identifiant technique seulement si besoin de support.

Le code de la Phase 5 attend la validation de Martial sur ces décisions.
