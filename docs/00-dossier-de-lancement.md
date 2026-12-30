# Dossier de lancement — Moov Connect AI

Projet : Moov Connect AI  
Contexte : Concours Moov Application 2027 — Moov Africa Côte d'Ivoire  
Version du dossier : 1.0  
Statut : Document de référence pour le démarrage du développement

---

## DOCUMENT 1 — PRÉSENTATION ET VISION DU PROJET

### 1.1. Présentation générale

Moov Connect AI est une plateforme intelligente destinée à améliorer le diagnostic, le suivi et l'optimisation de l'expérience des abonnés à la fibre optique.

La solution repose sur deux interfaces complémentaires :

1. Une application mobile destinée aux abonnés.
2. Une plateforme web destinée aux équipes techniques et opérationnelles de l'opérateur.

L'objectif est de rapprocher les informations collectées auprès des utilisateurs des outils d'analyse et de supervision afin de faciliter l'identification des dégradations de qualité de connexion, la détection d'incidents collectifs et l'amélioration progressive du réseau.

### 1.2. Problématique

Malgré les capacités offertes par la fibre optique, les abonnés peuvent rencontrer des dégradations de leur expérience Internet : lenteurs, instabilité, latence élevée, interruptions ou couverture Wi-Fi insuffisante.

L'origine de ces difficultés n'est pas toujours évidente pour l'utilisateur.

Un problème peut provenir :

- Du réseau Wi-Fi domestique.
- Du routeur ou de l'équipement de l'abonné.
- De la liaison Internet.
- D'un problème affectant plusieurs abonnés dans une même zone.
- D'un serveur de test ou d'un service externe.
- D'autres facteurs qui nécessitent une investigation technique.

Parallèlement, l'opérateur peut tirer profit d'une meilleure exploitation des informations issues des mesures, des réclamations et des données techniques disponibles.

Il existe donc une opportunité de rapprocher le diagnostic côté utilisateur de l'analyse côté opérateur, pour passer d'une approche principalement réactive à une approche plus proactive et préventive.

Cette proposition devra être évaluée et démontrée à travers un prototype fonctionnel. Elle ne doit pas présupposer de défaillances internes chez Moov Africa.

### 1.3. Vision

Construire une plateforme capable de transformer les données de connectivité en informations compréhensibles et exploitables, aussi bien pour les abonnés que pour les équipes techniques.

### 1.4. Objectifs généraux

- Améliorer la compréhension de la qualité de connexion des abonnés.
- Identifier les causes probables des dégradations.
- Proposer des recommandations adaptées.
- Faciliter le signalement et le suivi des incidents.
- Détecter des anomalies communes à plusieurs abonnés.
- Fournir aux équipes techniques une vue consolidée des événements.
- Introduire progressivement des capacités d'analyse prédictive.

### 1.5. Les cinq mécanismes fondamentaux

**Mécanisme 1 : Diagnostic intelligent**

Mesurer la qualité de connexion et identifier les causes probables des problèmes.

**Mécanisme 2 : Assistance et résolution**

Guider l'abonné, proposer des actions correctives et faciliter le signalement d'un problème.

**Mécanisme 3 : Corrélation collective**

Identifier les anomalies qui touchent plusieurs abonnés dans une même zone et sur une période proche.

**Mécanisme 4 : Détection prédictive**

Analyser les historiques afin d'identifier les tendances anormales et les risques potentiels de dégradation.

**Mécanisme 5 : Optimisation de l'expérience**

Fournir des recommandations pour améliorer l'utilisation du Wi-Fi, des équipements et de la connexion.

---

## DOCUMENT 2 — CAHIER DES CHARGES FONCTIONNEL

### 2.1. Les utilisateurs et leurs rôles

#### A. Abonné

Il doit pouvoir :

- Créer un compte.
- Se connecter.
- Renseigner les informations de son abonnement.
- Réaliser un diagnostic.
- Consulter ses résultats.
- Consulter son historique.
- Recevoir des recommandations.
- Déclarer un problème.
- Suivre un signalement.
- Recevoir des notifications.
- Consulter les incidents collectifs qui concernent sa zone, lorsqu'ils sont validés et publiables.

#### B. Agent support

Il doit pouvoir :

- Consulter les signalements.
- Consulter les résultats de diagnostic associés.
- Demander des informations complémentaires.
- Qualifier un signalement.
- Faire évoluer son statut.
- Ajouter des commentaires internes.
- Consulter l'historique de traitement.

#### C. Analyste réseau

Il doit pouvoir :

- Consulter les anomalies détectées.
- Examiner les mesures associées.
- Visualiser les concentrations géographiques d'anomalies.
- Examiner les alertes collectives.
- Confirmer ou rejeter une alerte.
- Proposer une investigation.
- Consulter les tendances et analyses.

#### D. Superviseur

Il doit pouvoir :

- Superviser les incidents.
- Consulter les indicateurs de performance.
- Affecter les incidents.
- Suivre leur résolution.
- Examiner les performances des équipes.
- Consulter les rapports.

#### E. Administrateur

Il doit pouvoir :

- Gérer les utilisateurs.
- Gérer les rôles et permissions.
- Configurer les zones.
- Gérer les paramètres des diagnostics.
- Gérer les serveurs de mesure.
- Consulter les journaux d'audit.
- Administrer les référentiels.

### 2.2. Application mobile abonné

#### Module 1 : Authentification

Fonctionnalités :

- Inscription.
- Connexion.
- Déconnexion.
- Réinitialisation du mot de passe.
- Gestion du profil.
- Gestion du consentement.
- Gestion des sessions.

Les comptes de démonstration doivent être distincts des comptes réels.

#### Module 2 : Tableau de bord

Afficher :

- État du dernier diagnostic.
- Qualité générale de la connexion.
- Débit descendant.
- Débit montant.
- Latence.
- Perte de paquets.
- Historique récent.
- Incidents et signalements en cours.
- Recommandations importantes.

Ne jamais afficher une qualité de connexion comme une mesure officielle de Moov si elle provient uniquement d'un test réalisé depuis le téléphone.

#### Module 3 : Diagnostic de connexion

L'utilisateur lance un test depuis son téléphone.

Le système doit mesurer autant que possible :

- Débit descendant.
- Débit montant.
- Latence aller-retour (RTT).
- Variation de latence (jitter).
- Perte de paquets.
- Qualité de réponse du serveur de test.
- Informations Wi-Fi accessibles au système d'exploitation.

Le diagnostic doit préciser :

- Les valeurs mesurées.
- La date et la durée du test.
- Le serveur utilisé.
- Les conditions du test.
- Le niveau de confiance.
- Les causes probables.
- Les recommandations.

Prévoir plusieurs catégories de résultats :

- Connexion satisfaisante.
- Dégradation probable du Wi-Fi.
- Dégradation probable de la connexion Internet.
- Latence anormale.
- Perte de paquets.
- Résultat insuffisant pour conclure.
- Test invalide ou serveur indisponible.

#### Module 4 : Historique

L'abonné peut :

- Consulter ses anciens tests.
- Comparer les résultats.
- Observer l'évolution de sa connexion.
- Filtrer les résultats par date.
- Consulter les diagnostics précédents.

#### Module 5 : Assistant intelligent

L'utilisateur peut décrire son problème en langage naturel.

Exemples :

- « Ma connexion devient lente chaque soir. »
- « Les vidéos se bloquent régulièrement. »
- « Je perds la connexion plusieurs fois dans la journée. »

L'assistant doit :

1. Comprendre la description.
2. Identifier les symptômes.
3. Poser éventuellement des questions complémentaires.
4. Exploiter les mesures disponibles.
5. Proposer des explications compréhensibles.
6. Recommander des actions adaptées.
7. Suggérer un signalement si nécessaire.

L'assistant ne doit jamais présenter une hypothèse comme une panne confirmée.

#### Module 6 : Signalement

L'abonné peut :

- Créer un signalement.
- Choisir une catégorie.
- Décrire son problème.
- Joindre éventuellement une capture ou une pièce justificative.
- Associer un diagnostic existant.
- Consulter le statut du signalement.
- Consulter les mises à jour.

Statuts :

- Nouveau.
- En attente de qualification.
- En cours d'analyse.
- En investigation.
- Résolu.
- Rejeté.
- Clôturé.

#### Module 7 : Notifications

Prévoir :

- Confirmation de signalement.
- Évolution du traitement.
- Demande d'information.
- Incident collectif confirmé dans la zone.
- Fin d'incident.

---

### 2.3. Tableau de bord opérateur

#### Module 1 : Vue générale

Afficher :

- Nombre de tests réalisés.
- Nombre d'abonnés actifs dans la plateforme.
- Nombre de signalements.
- Nombre d'anomalies détectées.
- Nombre d'alertes collectives.
- Nombre d'incidents confirmés.
- Répartition des problèmes par catégorie.
- Évolution de la qualité mesurée.

Toutes les statistiques doivent préciser leur périmètre et leur période.

#### Module 2 : Gestion des alertes

Une alerte peut provenir :

- D'une anomalie détectée dans les mesures.
- D'une concentration de signalements.
- D'une dégradation collective.
- D'une analyse prédictive.

Chaque alerte doit contenir :

- Identifiant.
- Date de détection.
- Zone concernée.
- Type d'anomalie.
- Nombre d'abonnés distincts concernés.
- Mesures justificatives.
- Niveau de priorité.
- Niveau de confiance.
- Source de l'alerte.
- Statut.

Actions :

- Examiner.
- Confirmer.
- Rejeter.
- Affecter.
- Transformer en incident.
- Ajouter un commentaire.

#### Module 3 : Cartographie

Afficher :

- Les zones couvertes par les données de démonstration.
- Les concentrations de mesures anormales.
- Les alertes collectives.
- Les incidents confirmés.
- Les zones présentant une dégradation récurrente.

Ne pas afficher de coordonnées personnelles précises sans justification et consentement.

#### Module 4 : Gestion des incidents

Un incident doit pouvoir être :

- Créé à partir d'une alerte.
- Qualifié.
- Affecté à une équipe.
- Mis à jour.
- Commenté.
- Résolu.
- Clôturé.

Conserver l'historique complet des événements.

#### Module 5 : Analyses

Afficher :

- Évolution temporelle des débits.
- Distribution de la latence.
- Répartition des pertes de paquets.
- Anomalies par zone.
- Heures de dégradation récurrentes.
- Incidents par catégorie.
- Temps de détection.
- Temps de traitement.

#### Module 6 : Analyse prédictive

Présenter :

- Les tendances anormales.
- Les zones présentant un risque de dégradation.
- Les indicateurs utilisés.
- L'horizon temporel.
- Le niveau de confiance.
- Les limites de la prédiction.

Les prédictions doivent être visuellement séparées des alertes et incidents confirmés.

---

## DOCUMENT 3 — CAHIER DES CHARGES TECHNIQUE

### 3.1. Architecture générale

L'architecture retenue est modulaire.

Composants :

1. Application mobile Flutter.
2. Backend Laravel.
3. Base de données PostgreSQL avec PostGIS.
4. Dashboard opérateur Vue.js.
5. Moteur analytique Python.
6. Serveur de mesure de connectivité.
7. API REST.

### 3.2. Rôle de chaque composant

#### Flutter

Responsabilités :

- Interface mobile.
- Authentification.
- Lancement des tests.
- Collecte des informations autorisées.
- Présentation des diagnostics.
- Signalements.
- Notifications.

#### Laravel

Responsabilités :

- Authentification et autorisation.
- Gestion des utilisateurs.
- Gestion des tests.
- Enregistrement des résultats.
- Orchestration des diagnostics.
- Gestion des signalements.
- Gestion des alertes et incidents.
- API pour les deux interfaces.
- Journalisation.

#### PostgreSQL / PostGIS

Responsabilités :

- Stockage relationnel.
- Gestion des historiques.
- Stockage des résultats.
- Gestion des zones géographiques.
- Requêtes spatiales.
- Agrégations statistiques.

#### Vue.js

Responsabilités :

- Tableau de bord.
- Gestion des alertes.
- Cartographie.
- Gestion des incidents.
- Visualisation analytique.

#### Python

Responsabilités :

- Analyse statistique.
- Détection d'anomalies.
- Corrélation spatio-temporelle.
- Analyse prédictive.
- Évaluation des modèles.

Python pourra être exposé par une API FastAPI lorsque cela sera nécessaire.

#### Serveur de mesure

Le serveur de mesure reçoit directement les tests de débit.

Le trafic de mesure ne doit pas transiter par le backend Laravel : Laravel crée la session et reçoit ensuite les résultats.

### 3.3. Architecture logique

```
Application Flutter
→ API Laravel
→ PostgreSQL

Application Flutter
→ Serveur de mesure
→ Résultats vers API Laravel

Dashboard Vue.js
→ API Laravel
→ PostgreSQL

Laravel
→ Moteur Python
→ Résultats analytiques
→ PostgreSQL
```

### 3.4. Organisation du développement

Adopter initialement un monolithe modulaire Laravel plutôt que plusieurs microservices.

Ne créer un service indépendant que si sa séparation apporte un réel bénéfice.

Les échanges entre les composants doivent être documentés.

---

## DOCUMENT 4 — MODÈLE DE DONNÉES

Le modèle initial doit comprendre les entités suivantes.

| Table | Rôle |
| --- | --- |
| users | Comptes utilisateurs |
| roles | Rôles |
| permissions | Permissions |
| user_profiles | Profils des abonnés |
| devices | Appareils utilisés |
| geographic_zones | Zones géographiques |
| test_servers | Serveurs de mesure |
| test_sessions | Sessions de diagnostic |
| network_measurements | Mesures réseau |
| wifi_measurements | Mesures Wi-Fi |
| diagnosis_runs | Exécutions de diagnostic |
| diagnosis_findings | Résultats et hypothèses |
| recommendations | Recommandations |
| user_reports | Signalements |
| alerts | Alertes générées |
| alert_evidence | Éléments justificatifs |
| incidents | Incidents qualifiés |
| incident_alerts | Relations alertes-incidents |
| incident_reports | Relations signalements-incidents |
| incident_events | Historique des événements |
| model_versions | Versions des modèles IA |
| diagnosis_feedback | Retours utilisateurs |
| audit_logs | Journal d'audit |

### 4.1. Principes de modélisation

- Utiliser des clés primaires cohérentes.
- Ajouter les clés étrangères.
- Définir les index utiles.
- Prévoir les dates de création et de mise à jour.
- Utiliser des migrations versionnées.
- Prévoir les suppressions logiques lorsque nécessaire.
- Éviter les doublons de mesures.
- Conserver la provenance des données.
- Prévoir la version des règles et modèles utilisés.

### 4.2. Distinction importante

Ne pas confondre :

- **Signalement** : déclaration effectuée par un abonné.
- **Alerte** : événement généré automatiquement par le système.
- **Incident** : événement qualifié et pris en charge par l'opérateur ou l'équipe de démonstration.

Ces trois objets doivent rester distincts.

### 4.3. Données géographiques

Une mesure peut être associée à une zone géographique choisie ou autorisée.

Utiliser PostGIS pour les opérations géographiques.

Ne pas enregistrer systématiquement l'adresse exacte de l'utilisateur.

---

## DOCUMENT 5 — SPÉCIFICATIONS DU DIAGNOSTIC INTELLIGENT

### 5.1. Objectif

Déterminer les causes probables d'une mauvaise expérience de connexion à partir des mesures disponibles.

### 5.2. Indicateurs

- Débit descendant.
- Débit montant.
- RTT.
- Jitter.
- Perte de paquets.
- Informations Wi-Fi.
- Serveur de mesure.
- Date et heure.
- Historique de l'utilisateur.

### 5.3. Règles de diagnostic initiales

Construire un moteur de règles explicables.

Exemples :

**Cas A** : débit faible et signal Wi-Fi faible

Hypothèse : dégradation probable du Wi-Fi local.

**Cas B** : débit faible sur plusieurs serveurs, avec perte de paquets

Hypothèse : dégradation possible sur le chemin réseau.

**Cas C** : latence élevée mais débit satisfaisant

Hypothèse : problème de latence ou de routage à investiguer.

**Cas D** : problème constaté sur un seul serveur

Hypothèse : serveur de test ou chemin vers ce serveur potentiellement défaillant.

**Cas E** : mesures insuffisantes

Résultat : diagnostic non concluant.

Les seuils doivent être configurables et adaptés aux conditions réelles de mesure. Ne pas inventer des seuils contractuels de Moov Africa.

### 5.4. Résultats

Chaque diagnostic doit contenir :

- Une conclusion.
- Une ou plusieurs hypothèses.
- Les valeurs observées.
- Les éléments justificatifs.
- Un niveau de confiance.
- Les recommandations.
- La version du moteur de diagnostic.

Ne pas obliger le système à donner une cause unique lorsque plusieurs explications sont possibles.

---

## DOCUMENT 6 — SPÉCIFICATIONS DE LA CORRÉLATION COLLECTIVE

### 6.1. Objectif

Identifier des dégradations qui concernent plusieurs abonnés dans une même zone et sur une période proche.

### 6.2. Fonctionnement

1. Collecter les résultats de diagnostic.
2. Associer les mesures à des zones autorisées.
3. Identifier les anomalies.
4. Regrouper les événements par zone et période.
5. Compter les abonnés distincts.
6. Évaluer la cohérence des symptômes.
7. Vérifier les anomalies éventuelles des serveurs de mesure.
8. Générer une alerte si les conditions sont réunies.
9. Présenter les éléments justificatifs à l'analyste.

### 6.3. Conditions

Ne pas compter plusieurs tests du même abonné comme plusieurs abonnés.

Prévoir :

- Des fenêtres temporelles configurables.
- Des seuils configurables.
- Un minimum d'abonnés distincts.
- Une prise en compte de la qualité des données.
- Une détection des erreurs de serveur de mesure.
- Un niveau de confiance.

Un seuil de trois abonnés distincts peut servir de valeur initiale pour une démonstration, mais ne constitue pas une règle universelle.

### 6.4. Exemple

Cinq abonnés situés dans une même zone réalisent des tests à des moments proches.

Quatre présentent :

- Une hausse de latence.
- Une baisse du débit.
- Des pertes de paquets.

Le système identifie une anomalie collective potentielle et génère une alerte.

Un analyste examine les éléments avant de confirmer un incident.

Le système ne doit pas affirmer qu'une fibre est coupée sans information technique permettant de le vérifier.

---

## DOCUMENT 7 — INTELLIGENCE ARTIFICIELLE

### 7.1. Objectifs

L'IA doit avoir une utilité concrète.

Fonctions envisagées :

1. Classification des symptômes.
2. Détection statistique des anomalies.
3. Corrélation spatio-temporelle.
4. Analyse prédictive.
5. Compréhension des descriptions en langage naturel.
6. Génération d'explications et de recommandations contextualisées.

### 7.2. Développement progressif

**Étape 1 : règles explicables**

Commencer par un moteur de diagnostic déterministe.

**Étape 2 : analyse statistique**

Détecter les variations anormales et les tendances.

**Étape 3 : apprentissage automatique**

Tester des algorithmes de classification, de clustering et de détection d'anomalies.

**Étape 4 : prédiction**

Estimer les risques de dégradation à partir de données historiques suffisamment représentatives.

**Étape 5 : assistant conversationnel**

Comprendre les descriptions des abonnés et expliquer les résultats.

### 7.3. Exigences

- Conserver les versions des modèles.
- Documenter les variables utilisées.
- Évaluer les performances.
- Éviter les fuites de données entre entraînement et test.
- Utiliser une séparation temporelle pour les évaluations prédictives.
- Afficher les limites des prédictions.
- Ne pas présenter des données simulées comme des observations réelles.

### 7.4. Données de démonstration

Prévoir des jeux de données synthétiques :

- Abonnés fictifs.
- Zones fictives.
- Mesures réseau.
- Mesures Wi-Fi.
- Signalements.
- Incidents historiques simulés.

Chaque jeu de données doit être identifié comme simulé.

---

## DOCUMENT 8 — SPÉCIFICATIONS DES API

Préfixe général : `/api/v1`

### Authentification

- `POST /auth/register`
- `POST /auth/login`
- `POST /auth/logout`
- `GET /auth/me`
- `POST /auth/forgot-password`
- `POST /auth/reset-password`

### Profil

- `GET /profile`
- `PUT /profile`
- `GET /profile/devices`

### Diagnostics

- `POST /tests`
- `GET /tests`
- `GET /tests/{id}`
- `POST /tests/{id}/results`
- `GET /tests/{id}/diagnosis`

### Signalements

- `POST /reports`
- `GET /reports`
- `GET /reports/{id}`
- `POST /reports/{id}/comments`

### Assistant

- `POST /assistant/messages`
- `GET /assistant/conversations`
- `GET /assistant/conversations/{id}`

### Dashboard opérateur

- `GET /operator/overview`
- `GET /operator/alerts`
- `GET /operator/alerts/{id}`
- `POST /operator/alerts/{id}/confirm`
- `POST /operator/alerts/{id}/reject`
- `GET /operator/incidents`
- `POST /operator/incidents`
- `PUT /operator/incidents/{id}`
- `GET /operator/analytics`
- `GET /operator/map`

### Administration

- `GET /admin/users`
- `POST /admin/users`
- `PUT /admin/users/{id}`
- `GET /admin/zones`
- `POST /admin/zones`
- `GET /admin/audit-logs`

Chaque endpoint doit avoir :

- Une validation.
- Une autorisation.
- Un format de réponse standardisé.
- Une gestion des erreurs.
- Une documentation.
- Des tests.

Ne pas considérer cette liste comme une implémentation déjà réalisée : elle constitue le contrat initial à développer et à ajuster.

---

## DOCUMENT 9 — SÉCURITÉ, CONFIDENTIALITÉ ET QUALITÉ

### 9.1. Sécurité

- Authentification sécurisée.
- Gestion des rôles et permissions.
- Protection des endpoints.
- Validation des entrées.
- Protection contre les accès non autorisés.
- Limitation du nombre de requêtes.
- Gestion sécurisée des secrets.
- HTTPS en environnement de déploiement.
- Journalisation des actions sensibles.
- Sauvegardes de la base de données.

### 9.2. Confidentialité

- Collecter uniquement les données nécessaires.
- Obtenir le consentement pour les données facultatives.
- Ne pas exposer les informations personnelles dans le dashboard.
- Prévoir des durées de conservation.
- Séparer les données d'identité des données analytiques lorsque possible.
- Permettre la suppression ou la rectification des données selon les règles applicables.

### 9.3. Limites techniques à respecter

Un téléphone ne peut pas diagnostiquer directement une coupure physique de fibre.

Un test mobile mesure la connexion de bout en bout, incluant notamment le Wi-Fi, l'équipement et le chemin réseau jusqu'au serveur de test.

Pour confirmer une panne de fibre ou d'équipement opérateur, il faudra disposer de données provenant des équipements concernés ou d'une validation technique de l'opérateur.

Les données de routeur, ONT ou supervision réseau ne doivent être intégrées que si un accès autorisé existe.

---

## DOCUMENT 10 — PLAN DE DÉVELOPPEMENT

### Phase 0 : Cadrage et initialisation

- Créer le dépôt Git.
- Définir l'arborescence.
- Définir les environnements.
- Rédiger l'architecture.
- Préparer les conventions de code.
- Définir les premiers contrats API.

Livrable : projet initialisé et documenté.

### Phase 1 : Socle technique

- Installer Laravel.
- Installer Flutter.
- Initialiser Vue.js.
- Configurer PostgreSQL et PostGIS.
- Configurer les migrations.
- Configurer les environnements.
- Mettre en place les premières API.

Livrable : les composants communiquent.

### Phase 2 : Authentification et utilisateurs

- Inscription.
- Connexion.
- Gestion des rôles.
- Protection des routes.
- Gestion du profil.

Livrable : authentification fonctionnelle sur mobile et web.

### Phase 3 : Mesures réseau

- Créer le serveur de mesure.
- Créer les sessions de test.
- Réaliser les mesures.
- Enregistrer les résultats.
- Afficher l'historique.

Livrable : un abonné peut réaliser et consulter un diagnostic.

### Phase 4 : Diagnostic intelligent

- Développer les règles.
- Identifier les anomalies.
- Générer les hypothèses.
- Proposer les recommandations.
- Afficher les niveaux de confiance.

Livrable : diagnostic explicable.

### Phase 5 : Signalements

- Création.
- Qualification.
- Suivi.
- Historique.
- Gestion des statuts.

Livrable : cycle de vie d'un signalement fonctionnel.

### Phase 6 : Corrélation collective

- Regroupement des anomalies.
- Analyse temporelle.
- Analyse géographique.
- Détection d'événements communs.
- Génération des alertes.

Livrable : alertes collectives démontrables.

### Phase 7 : Dashboard opérateur

- Indicateurs.
- Cartographie.
- Alertes.
- Incidents.
- Analyses.

Livrable : plateforme opérateur exploitable.

### Phase 8 : IA avancée

- Analyse statistique.
- Détection d'anomalies.
- Prédictions expérimentales.
- Assistant conversationnel.
- Évaluation des performances.

Livrable : démonstration IA documentée.

### Phase 9 : Intégration et validation

- Tests fonctionnels.
- Tests de sécurité.
- Tests d'intégration.
- Correction des anomalies.
- Préparation de la démonstration.
- Documentation finale.

Livrable : version candidate à la présentation.

---

## DOCUMENT 11 — ORGANISATION DU CODE

Arborescence cible :

```
MOOV-CONNECT-AI/
│
├── mobile/
│   └── app_flutter/
│
├── backend/
│   └── api_laravel/
│
├── dashboard/
│   └── operator_vue/
│
├── ai-engine/
│   └── analytics_python/
│
├── measurement/
│   └── measurement-server/
│
├── database/
│   ├── migrations/
│   ├── seeders/
│   └── datasets/
│
├── documentation/
│   ├── architecture/
│   ├── functional/
│   ├── technical/
│   ├── api/
│   ├── database/
│   ├── security/
│   └── testing/
│
├── deployment/
│   └── docker/
│
├── scripts/
│
├── .gitignore
├── README.md
└── docker-compose.yml
```

L'agent peut adapter cette structure si une justification technique est fournie.

---

## DOCUMENT 12 — CRITÈRES D'ACCEPTATION

Le projet ne sera pas considéré comme fonctionnel simplement parce que les interfaces sont jolies.

### Application mobile

- L'utilisateur peut créer un compte.
- Il peut se connecter.
- Il peut lancer un test réel vers un serveur de mesure.
- Les résultats sont enregistrés.
- Le diagnostic présente des hypothèses justifiées.
- Les recommandations sont compréhensibles.
- L'utilisateur peut signaler un problème.
- Il peut suivre son signalement.

### Backend

- Les API sont documentées.
- Les validations fonctionnent.
- Les permissions sont vérifiées.
- Les données sont persistées.
- Les erreurs sont correctement gérées.
- Les tests automatisés couvrent les fonctions critiques.

### Dashboard

- L'agent support peut consulter les signalements autorisés.
- L'analyste peut consulter les alertes.
- Il peut examiner les éléments justificatifs.
- Il peut confirmer ou rejeter une alerte.
- Il peut créer et suivre un incident.
- Les graphiques utilisent les données réelles du prototype ou des données simulées clairement identifiées.

### IA

- Les règles de diagnostic sont explicables.
- Les anomalies collectives sont reproductibles.
- Les prédictions sont évaluées.
- Les données simulées sont clairement distinguées.
- Le système ne présente pas des hypothèses comme des faits.

---

## DOCUMENT 13 — SCÉNARIO PRINCIPAL DE DÉMONSTRATION

Le scénario principal doit illustrer la valeur des deux dimensions du projet.

1. Un abonné se connecte à l'application.
2. Il constate que sa connexion est lente.
3. Il lance un diagnostic.
4. Le système collecte les indicateurs.
5. Le moteur identifie une dégradation probable.
6. L'application lui propose des recommandations.
7. L'abonné constate que le problème persiste et crée un signalement.
8. D'autres abonnés fictifs ou de démonstration présentent des symptômes similaires dans la même zone.
9. Le moteur de corrélation identifie une anomalie collective potentielle.
10. Une alerte apparaît dans le dashboard opérateur.
11. L'analyste examine les éléments justificatifs.
12. Il confirme ou rejette l'alerte.
13. Si elle est confirmée, un incident est créé.
14. L'équipe suit son traitement.
15. L'abonné voit l'évolution de son signalement.

Ce scénario doit fonctionner de bout en bout, sans intervention manuelle cachée dans les étapes présentées comme automatiques.

---

## DOCUMENT 14 — LIVRABLES ATTENDUS

L'agent devra produire progressivement :

1. README général.
2. Document d'architecture.
3. Cahier des charges fonctionnel.
4. Cahier des charges technique.
5. Diagramme de cas d'utilisation.
6. Diagramme d'architecture.
7. Diagramme de séquence du diagnostic.
8. Modèle conceptuel et logique des données.
9. Migrations de base de données.
10. Documentation API.
11. Application Flutter.
12. Backend Laravel.
13. Dashboard Vue.js.
14. Serveur de mesure.
15. Moteur analytique Python.
16. Jeux de données de démonstration.
17. Tests automatisés.
18. Documentation d'installation.
19. Guide de démonstration.
20. Rapport des limites et perspectives.

Tous les documents doivent rester synchronisés avec l'implémentation réelle.

---

## DOCUMENT 15 — RÈGLES DE TRAVAIL DE L'AGENT IA

L'agent doit respecter les règles suivantes :

1. Ne pas commencer par coder toutes les fonctionnalités simultanément.
2. Lire et comprendre l'ensemble du dossier avant de proposer une architecture finale.
3. Identifier les ambiguïtés et les risques techniques.
4. Proposer les corrections nécessaires avant toute modification importante.
5. Commencer par le socle technique.
6. Travailler par modules.
7. Tester chaque module avant de passer au suivant.
8. Documenter chaque décision technique importante.
9. Ne jamais inventer des données réelles de Moov Africa.
10. Ne jamais présenter une simulation comme une intégration opérateur.
11. Ne jamais annoncer une fonctionnalité terminée sans l'avoir testée.
12. Respecter les conventions de nommage.
13. Éviter les duplications de logique.
14. Prévoir la gestion des erreurs.
15. Protéger les données personnelles.
16. Fournir les commandes d'installation et d'exécution.
17. Mettre à jour le README après chaque étape importante.
18. Maintenir une liste des fonctionnalités terminées, en cours et non commencées.
19. Signaler les blocages avant de poursuivre.
20. Privilégier une solution fonctionnelle, démontrable et maintenable plutôt qu'une architecture complexe inachevée.

---

## DÉFINITION DU SUCCÈS

La réussite du projet repose sur une démonstration cohérente d'une chaîne complète :

Mesure → Diagnostic → Recommandation → Signalement → Corrélation collective → Alerte opérateur → Gestion de l'incident.

L'intelligence artificielle doit apporter une valeur démontrable à cette chaîne.

Le projet doit pouvoir fonctionner de manière autonome avec des données de démonstration, tout en étant conçu pour permettre une future intégration autorisée avec les systèmes de Moov Africa.
