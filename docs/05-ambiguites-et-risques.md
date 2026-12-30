# Ambiguïtés, incohérences et risques — Moov Connect AI

**Phase :** 0 — Cadrage  
**Règle appliquée :** le document 15 demande d'identifier les ambiguïtés et de proposer les corrections avant toute modification importante.

Les propositions ci-dessous ne sont pas encore des décisions validées par Martial, sauf celles déjà imposées par la mission Phase 0 (arborescence documentée, pas de squelettes de frameworks).

## 1. Ambiguïtés et incohérences du dossier

### A1. Arborescence du document 11 et liste de la mission Phase 0

Le document 11 prévoit `mobile/app_flutter`, `dashboard/operator_vue`, `ai-engine/analytics_python`, `documentation/`, `deployment/docker` et un `docker-compose.yml` à la racine. La mission Phase 0 demande `backend/`, `mobile/`, `web-dashboard/`, `analytics/`, `infra/` et `docs/`.

**Proposition :** retenir l'arborescence plate de la Phase 0, ajouter `measurement/`, `data/` et `scripts/`. Justification dans [01-architecture.md](01-architecture.md).

### A2. Nom du dépôt et nom du produit

Le dépôt GitHub s'appelle `YM-FTTH`. Le produit s'appelle Moov Connect AI.

**Proposition :** conserver `YM-FTTH` comme nom de dépôt, utiliser Moov Connect AI partout dans la documentation et les interfaces.

### A3. Liste d'API incomplète par rapport au cahier fonctionnel

Le document 8 ne couvre pas les notifications, le consentement, les pièces jointes, la qualification des signalements côté support, l'affectation d'alerte, le passage d'alerte à incident, les serveurs de mesure, les paramètres de diagnostic, ni le détail d'un incident.

**Proposition :** le contrat [04-contrats-api.md](04-contrats-api.md) ajoute ces endpoints et les marque comme ajouts. À valider avant la Phase 2.

### A4. Deux interfaces, cinq rôles, un seul préfixe opérateur

Agent support, analyste, superviseur et administrateur n'ont pas les mêmes droits. Le document 8 range presque tout sous `/operator` et `/admin`.

**Proposition :** garder ces préfixes, porter la différence dans les permissions. L'agent support n'accède pas aux actions de confirmation d'alerte. L'analyste ne gère pas les utilisateurs.

### A5. Phase 1 « premières API » et Phase 2 authentification

La Phase 1 demande les premières API et que les composants communiquent. La Phase 2 porte l'authentification.

**Proposition :** en Phase 1, limiter les API à `GET /api/v1/health` et à la connexion base. L'authentification complète reste en Phase 2.

### A6. Moteur de diagnostic dans Laravel ou dans Python

Le document 3 donne à Laravel l'orchestration des diagnostics, et à Python l'analyse, la corrélation et la prédiction. Le document 5 décrit un moteur de règles, sans dire où il s'exécute.

**Proposition :** règles de diagnostic Phase 4 dans Laravel, versionnées et testées. Python prend la corrélation, les statistiques et la prédiction à partir des Phases 6 et 8. FastAPI seulement quand un appel HTTP interne devient nécessaire.

### A7. Cas B du diagnostic et nombre de serveurs

Le cas B parle d'un débit faible « sur plusieurs serveurs ». Le flux de base peut n'utiliser qu'un serveur.

**Proposition :** un diagnostic mono-serveur ne peut pas conclure au cas B. Il produit une hypothèse plus faible, ou `resultat_insuffisant` si les autres indicateurs manquent. Un second serveur pourra être ajouté plus tard.

### A8. Informations d'abonnement

L'abonné doit « renseigner les informations de son abonnement ». Aucun accès au système commercial de Moov Africa n'est fourni.

**Proposition :** champs déclaratifs, clairement non vérifiés auprès de l'opérateur. Aucun numéro de contrat réel n'est inventé.

### A9. Comptes de démonstration distincts des comptes réels

La règle est claire, le mécanisme ne l'est pas.

**Proposition :** `account_kind` = `demo` ou `standard`. Les comptes `demo` sont seedés. L'inscription publique crée des comptes `standard`. En soutenance, seuls des comptes de démonstration sont utilisés.

### A10. Notifications

Le mobile doit recevoir des notifications. Aucun canal n'est choisi : in-app, e-mail, push FCM.

**Proposition :** commencer par des notifications in-app en Phase 5. Le push Android pourra venir ensuite, s'il reste du temps avant la démo.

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

## 2. Risques techniques

### R1. Mesurer depuis un téléphone

Un test mobile mesure le Wi-Fi, l'équipement et le chemin jusqu'au serveur. Il ne prouve pas une coupure de fibre. La perte de paquets et le jitter sont plus délicats à mesurer de façon fiable qu'un débit HTTP.

**Effet :** diagnostic trop affirmatif, ou indicateur instable en démo.  
**Réduction :** catégories de résultat prudentes, niveau de confiance, serveur de mesure maîtrisé, pas de conclusion « fibre coupée ».

### R2. Serveur de mesure joignable

En local Windows, l'émulateur, un téléphone physique et le dashboard n'utilisent pas la même adresse. En démo, le serveur doit être accessible en HTTPS depuis les téléphones.

**Réduction :** documenter `10.0.2.2`, l'IP locale, et choisir tôt l'hébergement de démo.

### R3. PostGIS sous Windows

PostgreSQL + PostGIS s'installe plus simplement avec Docker Desktop. Sans Docker, l'installation native PostGIS sous Windows est plus fragile.

**Réduction :** Docker recommandé. Décision à confirmer si Docker Desktop ne peut pas être installé.

### R4. PHP 8.5 et Laravel

Laravel 13, version courante fin 2026, demande PHP 8.3 minimum et supporte PHP 8.5. Laravel 12 n'a plus que des correctifs de sécurité jusqu'au 24 février 2027.

**Réduction :** Phase 1 sur Laravel 13 et PHP 8.5, avec l'extension `pdo_pgsql`.

### R5. Permissions Wi-Fi et localisation

Selon Android, le SSID, le RSSI ou le type de réseau peuvent exiger une permission de localisation. Collecter le SSID augmente le risque vie privée.

**Réduction :** collecter seulement ce que l'OS autorise, ne pas stocker le SSID par défaut, prévoir un diagnostic dégradé si le Wi-Fi est inaccessible.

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

**Réduction :** `.env` ignoré, mots de passe d'exemple uniquement, pas de clé réelle dans Git.

### R10. Périmètre trop large pour une première version

Le dossier couvre mobile, dashboard, mesure, diagnostic, signalements, corrélation, IA et assistant.

**Réduction :** respecter les phases. La chaîne de succès du document 13 passe avant l'assistant et la prédiction.

### R11. Confusion simulation / intégration

Le concours concerne Moov Africa Côte d'Ivoire. Le risque est de laisser croire à une connexion aux systèmes de l'opérateur.

**Réduction :** bandeau de démonstration, `is_simulated`, zones fictives, aucune donnée opérateur inventée.

### R12. Files d'attente et traitement analytique

La corrélation et Python introduisent de l'asynchrone. Une alerte peut apparaître après un délai.

**Réduction :** statut de traitement visible, scénario de démo répété, pas d'étape automatique simulée par une action cachée.

## 3. Décisions demandées à Martial avant la Phase 1

1. **Arborescence** : valider la structure plate `backend/`, `mobile/`, `web-dashboard/`, `analytics/`, `measurement/`, `infra/`, `docs/`.
2. **Laravel 13** : valider ce choix avec PHP 8.5 local.
3. **Docker Desktop** : confirmer qu'il peut être utilisé pour PostgreSQL + PostGIS, sinon prévoir une installation native.
4. **Cible mobile de la Phase 1** : Android d'abord, appareil physique et/ou émulateur.
5. **Authentification** : Sanctum, jetons Bearer pour le mobile.
6. **Emplacement du moteur de règles** : Laravel en Phase 4, Python ensuite pour l'analyse.
7. **Notifications** : in-app d'abord.
8. **Hébergement de démonstration** : peut attendre, mais le serveur de mesure devra être joignable hors du PC le jour de la soutenance.

Tant que ces points bloquants de socle (1 à 4) ne sont pas tranchés, la Phase 1 peut préparer les squelettes sur les propositions ci-dessus, à condition de les noter comme provisoires.
