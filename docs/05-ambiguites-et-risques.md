# Ambiguïtés, incohérences et risques — Moov Connect AI

**Phase :** 4 — moteur de diagnostic implémenté  
**Règle appliquée :** le document 15 demande d'identifier les ambiguïtés et de proposer les corrections avant toute modification importante.

Les décisions validées par Martial sont marquées **validée**. Les autres propositions restent ouvertes.

## 1. Ambiguïtés et incohérences du dossier

### A1. Arborescence du document 11 et liste de la mission Phase 0

Le document 11 prévoit `mobile/app_flutter`, `dashboard/operator_vue`, `ai-engine/analytics_python`, `documentation/`, `deployment/docker` et un `docker-compose.yml` à la racine. La mission Phase 0 demande `backend/`, `mobile/`, `web-dashboard/`, `analytics/`, `infra/` et `docs/`.

**Proposition :** retenir l'arborescence plate de la Phase 0, ajouter `measurement/`, `data/` et `scripts/`. Justification dans [01-architecture.md](01-architecture.md).  
**Statut :** validée par Martial. Le trafic de mesure ne passe pas par Laravel.

### A2. Nom du dépôt et nom du produit

Le dépôt GitHub s'appelle `YM-FTTH`. Le produit s'appelle Moov Connect AI.

**Proposition :** conserver `YM-FTTH` comme nom de dépôt, utiliser Moov Connect AI partout dans la documentation et les interfaces.

### A3. Liste d'API incomplète par rapport au cahier fonctionnel

Le document 8 ne couvre pas les notifications, le consentement, les pièces jointes, la qualification des signalements côté support, l'affectation d'alerte, le passage d'alerte à incident, les serveurs de mesure, les paramètres de diagnostic, ni le détail d'un incident.

**Proposition :** le contrat [04-contrats-api.md](04-contrats-api.md) ajoute ces endpoints et les marque comme ajouts.  
**Statut :** structure validée par Martial le 30 décembre 2026, avec cinq précisions intégrées : distinction création manuelle / transformation d'alerte, isolation des signalements, accès aux incidents publiés par zone, limitation des routes publiques d'authentification, vérification d'e-mail et révocation des sessions.

### A4. Deux interfaces, cinq rôles, un seul préfixe opérateur

Agent support, analyste, superviseur et administrateur n'ont pas les mêmes droits. Le document 8 range presque tout sous `/operator` et `/admin`.

**Proposition :** garder ces préfixes, porter la différence dans les permissions. L'agent support n'accède pas aux actions de confirmation d'alerte. L'analyste ne gère pas les utilisateurs.  
**Statut :** appliquée en Phase 2.

### A5. Phase 1 « premières API » et Phase 2 authentification

La Phase 1 demande les premières API et que les composants communiquent. La Phase 2 porte l'authentification.

**Proposition :** en Phase 1, limiter les API à `GET /api/v1/health` et à la connexion base. L'authentification complète reste en Phase 2.  
**Statut :** Phase 2 réalisée. `health` reste public. Les routes d'inscription, connexion et reset sont publiques mais limitées en débit.

### A6. Moteur de diagnostic dans Laravel ou dans Python

Le document 3 donne à Laravel l'orchestration des diagnostics, et à Python l'analyse, la corrélation et la prédiction. Le document 5 décrit un moteur de règles, sans dire où il s'exécute.

**Proposition :** règles de diagnostic Phase 4 dans Laravel, versionnées et testées. Python prend la corrélation, les statistiques et la prédiction à partir des Phases 6 et 8. FastAPI seulement quand un appel HTTP interne devient nécessaire.  
**Statut :** validée par Martial comme recommandation par défaut.

### A7. Cas B du diagnostic et nombre de serveurs

Le cas B parle d'un débit faible « sur plusieurs serveurs ». Le flux de base peut n'utiliser qu'un serveur.

**Proposition :** un diagnostic mono-serveur ne peut pas conclure au cas B. Il produit une hypothèse plus faible, ou `resultat_insuffisant` si les autres indicateurs manquent. Un second serveur pourra être ajouté plus tard.

### A8. Informations d'abonnement

L'abonné doit « renseigner les informations de son abonnement ». Aucun accès au système commercial de Moov Africa n'est fourni.

**Proposition :** champs déclaratifs, clairement non vérifiés auprès de l'opérateur. Aucun numéro de contrat réel n'est inventé.  
**Statut :** appliquée en Phase 2.

### A9. Comptes de démonstration distincts des comptes réels

La règle est claire, le mécanisme ne l'est pas.

**Proposition :** `account_kind` = `demo` ou `standard`. Les comptes `demo` sont seedés. L'inscription publique crée des comptes `standard`. En soutenance, seuls des comptes de démonstration sont utilisés.  
**Statut :** appliquée en Phase 2.

### A10. Notifications

Le mobile doit recevoir des notifications. Aucun canal n'est choisi : in-app, e-mail, push FCM.

**Proposition :** commencer par des notifications in-app en Phase 5. Le push Android pourra venir ensuite, s'il reste du temps avant la démo.  
**Statut :** validée par Martial comme recommandation par défaut.

### A11. Assistant et IA avancée

L'assistant est un module mobile du document 2, et l'étape 5 du document 7, donc tardif.

**Proposition :** ne pas le construire avant la Phase 8. Le scénario principal du document 13 peut réussir sans assistant, car il repose sur mesure, diagnostic, signalement, corrélation et incident.

### A12. Livrables du document 14 dès le démarrage

Le document 14 liste 20 livrables, dont le cahier des charges, les diagrammes de cas d'utilisation, le modèle logique, les migrations et les applications.

**Proposition :** la Phase 0 livre le README, l'architecture, les contrats initiaux, le suivi et le dossier source. Les autres livrables suivent les phases. Le cahier des charges reste le dossier de lancement, sans réécriture.

### A13. « Test réel » et données simulées

Les critères d'acceptation demandent un test réel vers un serveur de mesure. Le scénario de démonstration utilise aussi d'autres abonnés fictifs.

**Proposition :** le parcours de l'abonné principal exécute un vrai test vers le serveur du prototype. Les autres abonnés de la zone peuvent être simulés, avec `is_simulated=true` visible. Aucune de ces mesures n'est présentée comme une observation Moov Africa.

### A14. Docker Compose à la racine ou dans `infra/`

Le document 11 place `docker-compose.yml` à la racine. La mission Phase 0 le place dans `infra/`.

**Proposition :** `infra/docker-compose.yml`, commande documentée depuis `infra/`.

### A15. Vérification d'e-mail avant usage métier

Le dossier demande une authentification sécurisée, sans politique explicite de vérification.

**Proposition retenue en Phase 2 :** connexion possible avant vérification, routes métier bloquées tant que l'adresse n'est pas vérifiée. Les comptes de démonstration sont pré-vérifiés.

## 2. Risques techniques

### R1. Mesurer depuis un téléphone

Un test mobile mesure le Wi-Fi, l'équipement et le chemin jusqu'au serveur. Il ne prouve pas une coupure de fibre. La perte de paquets reste non disponible avec HTTP/TCP. La variation du temps de réponse HTTP est un indicateur complémentaire, distinct d'un jitter réseau au sens strict.

**Effet :** diagnostic trop affirmatif, ou indicateur instable en démo.  
**Réduction :** catégories de résultat prudentes, niveau de confiance, serveur de mesure maîtrisé, pas de conclusion « fibre coupée ».

### R2. Serveur de mesure joignable

En local Windows, l'émulateur, un téléphone physique et le dashboard n'utilisent pas la même adresse. En démo, le serveur doit être accessible en HTTPS depuis les téléphones.

**Réduction :** port `8085`, `10.0.2.2` pour l'émulateur, IP locale pour le téléphone, `MEASUREMENT_PUBLIC_BASE_URL` distinct de `localhost`. Hébergement de démo encore ouvert.

### R3. PostGIS sous Windows

PostgreSQL + PostGIS s'installe plus simplement avec Docker Desktop. Sans Docker, l'installation native PostGIS sous Windows est plus fragile.

**Réduction :** Docker recommandé. Décision à confirmer si Docker Desktop ne peut pas être installé.  
**Statut :** validée par Martial. PostgreSQL + PostGIS via Docker Desktop.

### R4. PHP 8.5 et Laravel

Laravel 13, version courante fin 2026, demande PHP 8.3 minimum et supporte PHP 8.5. Laravel 12 n'a plus que des correctifs de sécurité jusqu'au 24 février 2027.

**Réduction :** Phase 1 sur Laravel 13 et PHP 8.5, avec l'extension `pdo_pgsql`.  
**Statut :** validée par Martial. Laravel 13.50 a bien été installé avec PHP 8.5.14.

### R5. Permissions Wi-Fi et localisation

Selon Android, le SSID, le RSSI ou le type de réseau peuvent exiger une permission de localisation. Collecter le SSID augmente le risque vie privée.

**Réduction :** collecter RSSI, vitesse de liaison, fréquence ou bande et état de connexion lorsque Android les fournit. Ne jamais collecter le SSID ni le BSSID. Chaque champ porte statut et provenance. Une collecte impossible n'empêche pas le diagnostic.  
**Statut :** collecte Wi-Fi intégrée après décision de Martial post-Phase 3.

### R6. Charge du serveur de mesure

Un test de débit consomme de la bande passante. Plusieurs tests simultanés en démo peuvent fausser les résultats.

**Réduction :** durée et taille de test bornées, un test à la fois par session, journaliser la qualité de réponse du serveur.

### R7. Corrélation sur un petit jeu de démo

Le seuil de trois abonnés distincts peut produire des alertes trop faciles, ou aucune alerte si les données sont trop propres.

**Réduction :** jeu synthétique reproductible, paramètres configurables, analyste obligatoire avant incident.

### R8. Données personnelles dans le dashboard et la carte

Une carte trop précise peut exposer un domicile.

**Réduction :** agrégation par zone, pas de point individuel sans consentement, identités masquées.

### R9. Secrets et dépôt public

Le dépôt GitHub est public.

**Réduction :** `.env` ignoré, mots de passe d'exemple uniquement, pas de clé réelle dans Git. Le mot de passe de démonstration local n'est documenté que pour la machine de développement.

### R10. Périmètre trop large pour une première version

Le dossier couvre mobile, dashboard, mesure, diagnostic, signalements, corrélation, IA et assistant.

**Réduction :** respecter les phases. La chaîne de succès du document 13 passe avant l'assistant et la prédiction.

### R11. Confusion simulation / intégration

Le concours concerne Moov Africa Côte d'Ivoire. Le risque est de laisser croire à une connexion aux systèmes de l'opérateur.

**Réduction :** bandeau de démonstration, `is_simulated`, zones fictives, aucune donnée opérateur inventée.

### R12. Files d'attente et traitement analytique

La corrélation et Python introduisent de l'asynchrone. Une alerte peut apparaître après un délai.

**Réduction :** statut de traitement visible, scénario de démo répété, pas d'étape automatique simulée par une action cachée.

### R13. Cookies SPA et CSRF en local HTTP

Le dashboard local tourne en HTTP. Les cookies `Secure` ne peuvent pas être exigés sur `http://127.0.0.1`.

**Réduction :** `HttpOnly` et `SameSite=Lax` dès le local ; `Secure` et HTTPS obligatoires hors machine locale.

## 3. Décisions de Martial

Validées le 30 décembre 2026 :

1. **Arborescence** : structure plate actuelle, avec `measurement/` séparé. **Validée.**
2. **Laravel 13** : Laravel 13 avec PHP 8.5 dans `backend/`. **Validée.**
3. **Docker Desktop** : PostgreSQL + PostGIS via Docker Desktop. **Validée.**
4. **Cible mobile de la Phase 1** : Android d'abord. **Validée.**
5. **Authentification** : Laravel Sanctum. **Validée.**
6. **Emplacement du moteur de règles** : Laravel d'abord. **Validée** comme recommandation par défaut.
7. **Notifications** : in-app d'abord. **Validée** comme recommandation par défaut.
8. **Mode dashboard** : cookies SPA Sanctum. **Validée** avant la Phase 2.
9. **Mode mobile** : jetons Bearer Sanctum. **Validée** avant la Phase 2.
10. **Compléments d'API** de [04-contrats-api.md](04-contrats-api.md) : **validés**, avec les cinq précisions de Martial.
11. **Technologie du serveur de mesure** : Go + Docker Compose sous WSL2 Ubuntu, port `8085`. **Validée** par Martial avant la Phase 3.
12. **Trafic de mesure** : Flutter parle directement au serveur Go. Laravel crée la session, délivre le jeton, puis reçoit les résultats. **Validée.**
13. **Jetons de mesure** : jetons temporaires signés HMAC-SHA256, expiration, périmètre, secret hors Git. **Appliquée en Phase 3.**
14. **Perte de paquets HTTP/TCP** : indicateur renvoyé comme non disponible plutôt qu'inventé. **Validée par Martial après la Phase 3.** Aucune déduction depuis HTTP/TCP. Une méthode UDP ou ICMP pourra être étudiée plus tard.
15. **Variation du temps de réponse HTTP** : indicateur complémentaire autorisé, avec dénomination explicite, limites documentées, sans le présenter comme un jitter réseau au sens strict. **Validée par Martial après la Phase 3.**
16. **Collecte Wi-Fi** : RSSI, vitesse de liaison, bande ou fréquence, état de connexion, facultatifs, avec provenance. Pas de SSID ni de BSSID. **Validée par Martial après la Phase 3.**
17. **Adresses de développement** : émulateur `10.0.2.2`, téléphone = IP locale du PC. HTTPS prévu pour la production. **Validée par Martial après la Phase 3.**

Encore ouvertes, à trancher avant le code du moteur Phase 4 ou plus tard :

18. **Hébergement de démonstration** : peut attendre, mais le serveur de mesure devra être joignable hors du PC le jour de la soutenance, en HTTPS.
19. **Canal mail de production** pour vérification d'e-mail et reset : le local utilise le journal Laravel.
20. **Durées de conservation** des sessions, journaux et futures pièces jointes.
21. **Protocole de perte de paquets** : rester sur « non disponible » jusqu'à une méthode UDP ou ICMP fiable.
22. **Conception du moteur de diagnostic** : voir [11-conception-moteur-diagnostic.md](11-conception-moteur-diagnostic.md). Martial a validé la conception générale, les quatre familles, les états serveur, les seuils Wi-Fi, la comparaison des débits et le contrat JSON. Décision explicite : un RSSI correct n'ajoute aucun bonus à `degradation_probable_connexion`. S4 et S12 restent à `0.35`. `M_wifi_absent` est retiré. Les frontières `0.34` / `0.35` / `0.36` sont implémentées en tests unitaires. **Conception validée, moteur codé en Phase 4.**

Encore ouvertes après l'implémentation Phase 4, à faire valider par Martial avant la Phase 5 :

23. **Historique contradictoire (R7)** : **validé par Martial le 30 décembre 2026.** Malus `-0.08` uniquement si les trois diagnostics précédents sont valides, concluants, même appareil, même serveur, moins de 24 heures. Sinon aucun malus.
24. **Serveur `degraded` et hypothèses réseau** : **validé par Martial.** Hypothèses réseau encore calculées, sans `G_qualite`, puis `-0.20`, sans devenir la conclusion.
25. **État serveur** : **validé par Martial.** Ne pas réinterroger Go au diagnostic. L'état vient de `measurement_server_status` produit par Go pendant la mesure. Un transfert nul ne suffit pas à `unavailable`. Absent ou ambigu → `unknown`, sans conclusion de serveur sain.
26. **Retour `POST /tests/{id}/feedback`** : reporté à la Phase 5, **validé par Martial.**
27. **Liste opérateur des tests** : reportée à la Phase 5, **validé par Martial.**
28. **Isolation géographique des diagnostics** : analyste, superviseur et support limités à leur zone. Seul `diagnosis.read.all` voit toutes les zones.

Conception Phase 5 validée par Martial le 30 décembre 2026, détaillée dans [12-conception-signalements.md](12-conception-signalements.md) :

29. **Périmètre Phase 5** : signalements, feedback, liste opérateur des tests, notifications in-app. Pas de corrélation ni d'incident automatique. **Validé.**
30. **`reports.read.any`** : remplacement par `reports.read.zone` et `reports.read.all`. **Validé.**
31. **Pièces jointes, réouverture, rôle de l'analyste** : décisions 3, 5 et 6 de `docs/12`. **Validé.**
32. **Pièces jointes** : 5 Mo par fichier, MIME réel, magic bytes, nom serveur, disque privé, contrôle à chaque téléchargement. **Validé.**
33. **Anti-doublon** : index unique partiel PostgreSQL, `23505` → `409`. **Validé.**
34. **`report_events`** : append-only, trigger, transition atomique. **Validé.** Point d'attention : conservation de l'historique en cas de suppression de compte.
35. **Zone manquante** : `non_affecte`, jamais de zone arbitraire, file réservée au rôle global. **Validé.**

Implémentation Phase 5 : le cycle de vie des signalements suit ces décisions. Décision de Martial sur la PR #8 : le sélecteur de pièces jointes Flutter est différé à la Phase 8. La conservation RGPD de `report_events` reste à valider avant la Phase 9.

Phase 6 PR A : l'analyste est en lecture seule sur les alertes. Support, superviseur et administrateur portent les permissions de qualification. Les valeurs 10 et 40 % sont expérimentales. La détection collective n'est pas encore active.
