# Analyse critique et vision reformulée — Moov Connect AI

**Phase :** 0 — Cadrage, complété pour satisfaire le [prompt de lancement](00b-prompt-de-lancement.md)  
**Sources :** [dossier de lancement](00-dossier-de-lancement.md), [ambiguïtés et risques](05-ambiguites-et-risques.md)

Ce document reformule la vision et porte un regard critique sur le dossier maître. Il ne remplace pas le dossier source.

## 1. Vision reformulée

Moov Connect AI est un prototype de concours qui aide deux publics à lire la même chaîne d'événements, sans prétendre remplacer les outils internes de l'opérateur.

Pour l'abonné, l'application mobile sert à :

- mesurer la connexion de bout en bout depuis le téléphone ;
- comprendre des causes probables, jamais une panne confirmée ;
- recevoir des recommandations compréhensibles ;
- signaler un problème et suivre son traitement.

Pour les équipes, le dashboard sert à :

- voir des indicateurs de prototype, avec périmètre et période ;
- examiner des alertes collectives justifiées ;
- confirmer ou rejeter une alerte avant tout incident ;
- suivre le traitement, sans exposer d'identité personnelle inutile.

La chaîne de succès reste :

Mesure → Diagnostic → Recommandation → Signalement → Corrélation collective → Alerte → Incident.

L'IA n'a de valeur que si elle rend cette chaîne plus explicable. Elle commence par des règles, pas par un modèle opaque.

Le prototype doit fonctionner seul, avec des données de démonstration identifiées comme telles. Une intégration future aux systèmes de Moov Africa n'aura lieu que si un accès autorisé existe. Aucune donnée réelle de l'opérateur n'est inventée.

## 2. Ce que le dossier fixe clairement

- Deux interfaces : Flutter pour l'abonné, Vue.js pour l'opérateur.
- Laravel comme monolithe modulaire, PostgreSQL + PostGIS, Python pour l'analyse, API REST.
- Le trafic de mesure ne transite pas par Laravel.
- Signalement, alerte et incident sont trois objets distincts.
- Un test mobile n'est pas une mesure officielle de Moov.
- Les phases imposent de commencer par le socle, puis l'authentification, puis la mesure.

## 3. Points critiques

### 3.1. Le dossier mélange ambition de produit et prototype de concours

Les documents 2, 8 et 14 décrivent un système presque complet : cinq rôles, assistant, prédiction, administration, notifications. Le document 13, lui, décrit une démonstration plus étroite. Sans priorisation, le risque est de produire beaucoup d'écrans et peu de chaîne démontrable.

**Conséquence retenue :** respecter les phases. La chaîne du document 13 passe avant l'assistant et la prédiction.

### 3.2. La mesure mobile ne peut pas prouver une panne opérateur

Le document 9 le dit, le document 5 aussi. Pourtant certains libellés du cahier fonctionnel pourraient laisser croire à un diagnostic réseau opérateur.

**Conséquence retenue :** catégories prudentes, niveau de confiance, disclaimer obligatoire, aucune conclusion « fibre coupée ».

### 3.3. Les API du document 8 sont incomplètes

Notifications, consentement, pièces jointes, qualification support, serveurs de mesure et paramètres de diagnostic manquent. Le contrat [04-contrats-api.md](04-contrats-api.md) les ajoute et les marque comme tels.

### 3.4. L'arborescence du document 11 n'est pas celle du dépôt

Le document 11 imbrique les frameworks. Le dépôt retient une structure plate, avec `measurement/` séparé. Cette décision a été validée par Martial.

### 3.5. « Aucun endpoint non protégé » et Phase 1

Le prompt de lancement interdit tout endpoint non protégé. La Phase 1 doit pourtant prouver que les composants communiquent, avant l'authentification complète de la Phase 2.

**Conséquence retenue :** un seul endpoint public, `GET /api/v1/health`, minimal, sans donnée sensible, avec limitation de débit. Tout le reste, y compris `GET /api/v1/meta`, exige Sanctum. Justification détaillée dans [04-contrats-api.md](04-contrats-api.md).

### 3.6. Données d'abonnement et comptes de démonstration

Aucun accès au système commercial de Moov Africa n'est fourni. Les informations d'abonnement resteront déclaratives. Les comptes `demo` seront distincts des comptes `standard`.

### 3.7. Le moteur Python n'est pas nécessaire au socle

Le document 3 prévoit Python. Le prompt de lancement aussi. En Phase 1, un squelette FastAPI n'apporte pas la preuve que les composants communiquent. Le README `analytics/` est conservé. Python deviendra utile à partir de la corrélation et de l'IA.

## 4. Incohérences déjà traitées ailleurs

Les incohérences d'arborescence, d'API, de rôles, de diagnostic mono-serveur et de notifications sont listées dans [05-ambiguites-et-risques.md](05-ambiguites-et-risques.md). Les modules et leurs dépendances sont dans [08-modules-et-dependances.md](08-modules-et-dependances.md). Le modèle conceptuel est dans [09-modele-conceptuel.md](09-modele-conceptuel.md). Le plan et les critères de chaque phase sont dans [10-plan-et-criteres-acceptation.md](10-plan-et-criteres-acceptation.md).
