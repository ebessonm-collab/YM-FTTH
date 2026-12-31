# Conception mobile — Phase C

**Statut :** conception. Aucun code applicatif n'est écrit à cette étape.  
**Base :** `main` au commit `ae0caa80454b65d09835bc974fe86fba248faabc` (fusion de la PR #15).  
**Périmètre d'exécution :** Phase C du plan `docs/15`. La Phase D (dashboard) n'est pas commencée.

Cette conception ne modifie pas le moteur de corrélation `6.1.0`, les seuils, l'admissibilité, ni le scheduler. `CORRELATION_SCHEDULER_ENABLED=false` reste la valeur par défaut. Aucune donnée réelle de Moov Africa n'est inventée. Aucune intégration opérateur n'est prétendue.

## 1. Existant inspecté

L'application Flutter est une seule page d'accueil après connexion (`mobile/lib/main.dart`).

Fichiers actuels :

- `auth_api.dart` : login, `register()` déjà présent côté client, restauration de session, logout ;
- `measurement_api.dart` : test réel, historique ;
- `reports_api.dart` et `reports_panel.dart` : création, liste, détail, réouverture, feedback, notifications lues seulement ;
- `diagnosis_result_card.dart`, `wifi_info.dart`, `token_store.dart`, `config.dart`, `health_api.dart`.

`AuthApi.register()` existe, mais l'écran de connexion n'offre aucun lien d'inscription. Le profil, les consentements, la zone, le sélecteur de fichiers, le marquage des notifications comme lues et les incidents publiés ne sont pas branchés.

`TokenStore` utilise déjà `flutter_secure_storage` (`SecureTokenStore`). Les tests injectent `MemoryTokenStore`.

Permissions Android actuelles : `INTERNET`, `ACCESS_NETWORK_STATE`, `ACCESS_WIFI_STATE`. Pas de permission de stockage.

`pubspec.yaml` : `material_ui`, `cupertino_icons`, `http`, `flutter_secure_storage`. Pas de sélecteur de fichiers.

Les tests widget (7) couvrent connexion, jeton absent, historique sans perte de paquets inventée, Wi-Fi sans SSID/BSSID, diagnostic, préremplissage du signalement. Ils n'utilisent pas d'appareil réel.

Le README mobile dit encore que le sélecteur est différé à la Phase 8. `docs/15` le place désormais en Phase C.

## 2. Périmètre exact

Inclus, d'après `docs/15` §8 et Phase C :

- inscription visible ;
- profil, consentements et zone déclarative ;
- navigation multi-écrans ;
- parcours de test et historique plus lisibles ;
- parcours de signalement ;
- sélecteur de fichiers et envoi de pièces jointes, une fois réellement implémenté et testé ;
- notifications in-app, y compris le marquage comme lues ;
- incidents publiés de la zone de l'abonné ;
- UI plus claire, en français.

Exclus :

- dashboard opérateur (Phase D) ;
- push FCM, e-mail, assistant ;
- essai sur téléphone Android réel (Phase F) ;
- toute modification du moteur, des seuils, de l'admissibilité ou du scheduler ;
- présentation du sélecteur comme disponible avant implémentation et tests.

Jusqu'ici, le sélecteur était reporté et ne devait jamais être présenté comme disponible. Cette règle reste vraie pendant la conception et tant que l'implémentation n'est pas livrée et testée.

## 3. Contrats API déjà disponibles

Aucun endpoint backend nouveau n'est nécessaire pour le périmètre recommandé.

| Besoin mobile | Endpoint existant |
| --- | --- |
| Inscription | `POST /auth/register` |
| Connexion / session / déconnexion | `POST /auth/login`, `GET /auth/me`, `POST /auth/logout` |
| Vérification d'e-mail | `POST /auth/email/verification-notification` |
| Profil, zone, consentements | `GET/PUT /profile`, `GET /zones`, `GET/PUT /profile/consents` |
| Tests, diagnostic, historique | `POST /tests`, `GET /tests`, `GET /tests/{id}`, `GET /tests/{id}/diagnosis` |
| Signalements | `POST/GET /reports`, `GET /reports/{id}`, `POST /reports/{id}/reopen` |
| Pièces jointes | `POST /reports/{id}/attachments` (champ `file`), `GET /reports/{id}/attachments/{attachment}` |
| Notifications | `GET /notifications`, `POST /notifications/{id}/read` |
| Incidents publiés | `GET /zones/{id}/published-incidents` |

`GET /auth/me` et `GET /profile` renvoient déjà `profile.geographic_zone_id` et la zone. Le détail d'un signalement renvoie déjà `attachments[]` (`id`, `original_name`, `mime_type`, `size_bytes`).

Limites pièces jointes, déjà appliquées par l'API :

- JPEG, PNG, PDF uniquement ;
- magic bytes : JPEG `FF D8 FF`, PNG `89 50 4E 47 0D 0A 1A 0A`, PDF `%PDF-` ;
- 5 Mo par fichier, 3 fichiers par signalement ;
- le serveur ignore le type déclaré et le nom client pour le stockage.

Jeton Sanctum : expiration par défaut `SANCTUM_TOKEN_EXPIRATION_MINUTES=10080` (7 jours), plus `expires_at` à l'émission.

## 4. Architecture Flutter proposée

Rester simple. Pas de Riverpod, Bloc, ni routeur tiers.

- `MaterialApp` + `Navigator` ;
- un `SessionController` léger (`ChangeNotifier`) pour l'utilisateur courant, la déconnexion et l'expiration ;
- clients API existants conservés et étendus, sans réécriture des modules qui fonctionnent ;
- écrans : connexion, inscription, coquille authentifiée.

Navigation recommandée : barre inférieure à 5 entrées.

1. Accueil : lancer un test, dernier résultat, diagnostic.
2. Historique : tests passés, détail et diagnostic d'une session.
3. Signalements : liste, création, détail, pièces jointes.
4. Incidents : incidents publiés de la zone du profil.
5. Profil : compte, zone, consentements, déconnexion.

Les notifications in-app restent accessibles depuis l'accueil ou une icône de la barre, avec compteur des non lues.

Découpage proposé, sans casser les fichiers actuels :

- conserver `auth_api.dart`, `measurement_api.dart`, `reports_api.dart`, `wifi_info.dart`, `token_store.dart` ;
- ajouter `profile_api.dart`, `incidents_api.dart` ;
- extraire les écrans hors de `main.dart` au fur et à mesure, sans changer les contrats HTTP.

### Paquets

| Paquet | Justification | Licence | Permissions Android |
| --- | --- | --- | --- |
| `file_picker` | Sélecteur système de fichiers, filtre JPEG/PNG/PDF | MIT | Aucune permission de stockage large. Le sélecteur système (Storage Access Framework) suffit. |
| `flutter_secure_storage` | Déjà présent, jeton Sanctum | BSD-3-Clause | Aucune permission supplémentaire |
| `http` | Déjà présent | BSD-3-Clause | `INTERNET` déjà déclarée |

Aucun autre paquet n'est recommandé. Le hors-ligne se détecte par l'échec réseau de `http`, sans `connectivity_plus`.

## 5. Sélecteur de fichiers

Paquet recommandé : `file_picker`.

Règles client, alignées sur l'API :

- types proposés : `.jpg`, `.jpeg`, `.png`, `.pdf` ;
- refus local si taille > 5 Mo ;
- refus local si le signalement a déjà 3 pièces ;
- contrôle des magic bytes côté client avant envoi, en plus du contrôle serveur ;
- envoi `multipart/form-data`, champ `file`, avec le jeton Bearer ;
- messages français : type refusé, fichier trop volumineux, limite de 3 fichiers, refus API (`422`, `404`, `409`, `401`).

Si l'API refuse, le fichier n'est pas présenté comme joint. Le message serveur est affiché. Un échec d'envoi ne supprime pas le signalement déjà créé.

Le téléchargement d'une pièce déjà jointe passe par `GET /reports/{id}/attachments/{attachment}`, authentifié. Recommandation : lister les pièces et permettre le téléchargement vers un fichier temporaire, sans ouvrir de lien public.

Le sélecteur n'apparaît dans l'UI qu'après implémentation et tests widget avec HTTP simulé. Avant cela, aucun libellé ne doit laisser croire qu'il est disponible.

## 6. Inscription, profil, zone, consentements

Inscription visible depuis l'écran de connexion. Corps : `name`, `email`, `password`, `password_confirmation`, `consent_terms=true`, `client=mobile`, `device_name=flutter-android`.

Après inscription, le compte n'est pas vérifié. Les routes métier restent bloquées tant que l'e-mail n'est pas vérifié. L'écran doit l'expliquer et proposer le renvoi du message de vérification.

Profil :

- lecture `GET /profile` ;
- mise à jour du nom, de la zone (`GET /zones`) et des informations d'abonnement déclaratives ;
- rappel : ces informations ne sont pas vérifiées auprès de Moov Africa ;
- consentements `terms`, `measurements`, `precise_location`, `notifications`.

La zone reste déclarative. Elle n'est jamais déduite d'une géolocalisation précise. Le consentement `precise_location` peut être affiché, sans collecter de coordonnées en Phase C.

Sans zone de profil, l'écran incidents affiche un état vide invitant à choisir une zone. Il n'invente pas de zone par défaut.

## 7. Signalements, historique, notifications

Parcours de signalement :

- création manuelle ou depuis le dernier diagnostic ;
- catégorie proposée, jamais imposée comme cause ;
- liste, détail, historique visible, réouverture si `resolu` ;
- pièces jointes seulement une fois le sélecteur livré.

Historique des tests : liste actuelle conservée, écran dédié, détail d'une session et diagnostic via les endpoints existants. Perte de paquets toujours « Non disponible ». Variation du temps de réponse HTTP jamais appelée jitter. Aucun SSID/BSSID.

Notifications : liste déjà affichée. Ajouter le marquage comme lue (`POST /notifications/{id}/read`). Pas de push.

## 8. Incidents publiés

`GET /zones/{zone}/published-incidents` avec la zone du profil.

Affichage limité aux champs publics : `id`, `title`, `status`, `zone_id`, `published_at`, `is_simulated`, `simulation_label`.

Si `is_simulated=true`, afficher le libellé `Simulation — données fictives`. Un incident n'est jamais présenté comme une coupure de fibre ni comme une confirmation de panne opérateur. Aucune donnée interne : pas de résumé interne, pas de commentaires, pas d'assignation, pas d'identité d'abonné, pas de signalement lié.

Un abonné d'une zone réelle ne voit jamais d'incident fictif : l'API filtre déjà. Le mobile n'ajoute aucun incident local.

## 9. Jeton Sanctum

État actuel : stockage sécurisé déjà en place. `restoreSession()` appelle `GET /auth/me` et efface le jeton si l'appel échoue. `logout()` révoque côté API puis efface le stockage local, même si l'API est injoignable.

Recommandation Phase C :

- conserver `flutter_secure_storage` ;
- sur `401` en cours d'usage, effacer le jeton et revenir à la connexion ;
- déconnexion explicite depuis le profil et la barre ;
- ne jamais journaliser le jeton ;
- ne pas stocker le mot de passe.

## 10. Règles maintenues

- aucun SSID/BSSID ;
- perte de paquets toujours « Non disponible » ;
- variation du temps de réponse HTTP jamais appelée jitter ;
- aucune donnée Moov réelle ;
- aucune prétention d'intégration opérateur ;
- un test téléphone n'est pas une mesure officielle de Moov Africa ;
- un diagnostic reste une hypothèse ;
- un signalement reste une déclaration d'abonné.

## 11. Accessibilité, langue, états

- interface en français, avec accents ;
- libellés de boutons et champs explicites ;
- contrastes Material 3 conservés ;
- cibles tactiles suffisantes ;
- états chargement, vide, erreur, hors ligne sur chaque écran réseau ;
- message hors ligne distinct d'une erreur métier ;
- bannière de démonstration conservée.

## 12. Plan de tests

Tests widget avec HTTP simulé, sans appareil :

- inscription visible et envoi du corps attendu ;
- navigation entre les 5 écrans ;
- profil : lecture, changement de zone, consentements ;
- historique et détail d'un test, perte de paquets « Non disponible » ;
- signalement : création, détail, réouverture ;
- sélecteur : refus local type/taille/quatrième fichier ; envoi multipart simulé ; affichage du refus API ;
- notifications : liste et marquage comme lue ;
- incidents publiés : libellé de simulation, zone absente, `404` autre zone ;
- `401` : retour connexion ;
- non-régression : pas de SSID/BSSID, pas de jitter, pas de perte inventée.

Ce qui ne peut être prouvé qu'en Phase F sur appareil réel :

- sélecteur système Android réel ;
- `flutter_secure_storage` sur téléphone ;
- mesure radio Wi-Fi réelle ;
- envoi réel d'un fichier de 5 Mo ;
- rotation, clavier, petite largeur d'écran.

## 13. Écarts avec docs/04

Aucun endpoint manquant pour le périmètre recommandé. Les écarts sont d'interface, pas de contrat :

- le mobile n'appelle pas encore profil, zones, consentements, pièces jointes, marquage des notifications, incidents publiés ;
- `docs/04` §10.1 décrit déjà l'accès aux incidents publiés ;
- le libellé public des incidents est déjà `Simulation — données fictives` depuis la Phase B.

Tout changement backend serait une décision. Recommandation : aucun changement backend en Phase C.

## 14. Ambiguïtés et décisions à valider

1. **Navigation.** Recommandation : barre inférieure à 5 entrées (accueil, historique, signalements, incidents, profil).
2. **Gestion d'état.** Recommandation : `ChangeNotifier` léger, sans Riverpod ni Bloc.
3. **Sélecteur.** Recommandation : `file_picker`, sélecteur système, sans permission de stockage large.
4. **Téléchargement des pièces.** Recommandation : lister et télécharger via l'endpoint authentifié.
5. **Inscription.** Recommandation : écran d'inscription visible, plus renvoi de vérification d'e-mail. Mot de passe oublié reporté, sauf demande contraire.
6. **Notifications.** Recommandation : marquage comme lue. Pas de push.
7. **Commentaires abonné.** L'API permet `POST /reports/{id}/comments`. Recommandation : les afficher s'ils sont déjà renvoyés, et permettre un commentaire non interne. Les commentaires internes restent invisibles.
8. **Zone absente.** Recommandation : état vide, invitation à choisir une zone dans le profil. Aucune zone par défaut.
9. **Historique d'un ancien test.** Recommandation : ouvrir le diagnostic via `GET /tests/{id}/diagnosis`.
10. **Backend.** Recommandation : aucun changement backend en Phase C.
11. **iOS.** Le dépôt n'a qu'un projet Android. Recommandation : Phase C Android seulement.
12. **Appareils.** `POST /profile/devices` existe. Recommandation : ne pas l'ajouter en Phase C, hors périmètre `docs/15`.
13. **Libellés actuels sans accents.** Recommandation : rétablir le français accentué dans les nouveaux écrans et les écrans retouchés.

## 15. Risques

| Risque | Niveau | Réduction proposée |
| --- | --- | --- |
| Sélecteur présenté comme disponible avant d'être livré | P0 | aucun libellé d'envoi avant implémentation et tests |
| Fichier hors type ou trop volumineux envoyé quand même | P0 | contrôles client + refus API affiché |
| Incident fictif lu comme panne réelle | P0 | libellé obligatoire, disclaimer, filtre API |
| SSID/BSSID ou perte de paquets inventée | P0 | règles actuelles conservées et retestées |
| Jeton en clair | P0 | conserver `flutter_secure_storage` |
| Zone inventée pour afficher des incidents | P1 | état vide si le profil n'a pas de zone |
| Régression du parcours de test actuel | P1 | conserver les clients existants, tests de non-régression |
| Sélecteur réel non prouvé hors appareil | P1 | tests widget maintenant, Phase F ensuite |
| Dépendance lourde inutile | P2 | un seul nouveau paquet, `file_picker` |

## 16. Suite

Cette conception attend la validation de Martial. Aucun code applicatif n'est écrit avant cette validation. La Phase D n'est pas commencée. La PR reste en brouillon et n'est pas fusionnée.
