# Conception du moteur de diagnostic intelligent — Phase 4

**Statut :** conception validée par Martial sur le fond, avec les dernières corrections documentaires de relecture finale. Aucun code du moteur n'est écrit dans cette étape.  
**Décision d'emplacement :** règles dans Laravel d'abord, conformément à la décision Phase 1.  
**Références :** [dossier de lancement](00-dossier-de-lancement.md) document 5, [décisions post-Phase 3](05-ambiguites-et-risques.md), [contrats API](04-contrats-api.md).

Ce document fixe les règles, indicateurs, seuils, la formule de confiance, les scénarios et le format de résultat. Les seuils sont des valeurs initiales de prototype, paramétrables. Ils ne sont pas des valeurs officielles de Moov Africa. Aucune offre réelle d'abonné n'est inventée.

## 1. Indicateurs utilisés

Un test mobile mesure le chemin de bout en bout : Wi-Fi ou autre accès local, équipement de l'abonné, réseau jusqu'au serveur de mesure du prototype. Il ne voit pas l'état interne de la fibre, de l'ONT ou du réseau opérateur.

| Indicateur | Source | Fiabilité pour le diagnostic | Limites |
| --- | --- | --- | --- |
| Débit descendant | Transfert HTTP réel vers le serveur Go | Bonne pour le débit observé pendant le test | Dépend du Wi-Fi, de la charge locale, de la durée courte du test et du serveur |
| Débit montant | Envoi HTTP réel vers le serveur Go | Bonne pour le débit observé pendant le test | Comparé séparément au débit montant déclaré, s'il est renseigné |
| Latence | Médiane des temps de réponse HTTP `/ping` | Utile comme ordre de grandeur | Inclut le temps applicatif HTTP |
| Variation du temps de réponse HTTP | Moyenne des écarts absolus entre temps de réponse HTTP successifs | Appoint seulement | Ce n'est pas un jitter réseau au sens strict. Elle ne crée jamais une conclusion seule |
| Perte de paquets | Aucune mesure fiable avec HTTP/TCP | Non utilisée | Reste **non disponible**. Jamais déduite des échanges HTTP/TCP |
| RSSI Wi-Fi | Android `WifiManager`, si disponible | Utile pour classer le signal | Absent hors Wi-Fi, permission refusée, ou valeur invalide |
| Vitesse de liaison Wi-Fi | Android, si disponible | Corroboration du RSSI, même groupe radio | Débit radio négocié, pas le débit Internet |
| Bande ou fréquence | Android, si disponible | Contexte seulement | Ne constitue pas une preuve de panne et n'ajoute aucun bonus de confiance |
| État de connexion | `ConnectivityManager` | Distingue Wi-Fi, hors Wi-Fi, inconnu | Hors Wi-Fi, le Wi-Fi n'est pas une donnée manquante : il est non applicable |
| Historique de l'abonné | Sessions précédentes du même compte | Renforce une hypothèse déjà émise | Un test isolé n'est pas une preuve négative |
| État du serveur de mesure | `GET /health`, joignabilité, `server_response_quality` | Distingue `ok`, `degraded`, `unavailable` | Un serveur de prototype n'est pas un serveur Moov |
| Débits déclarés | `declared_download_mbps`, `declared_upload_mbps` | Utiles seulement s'ils sont renseignés | Non vérifiés auprès de Moov Africa. Chaque sens est comparé séparément |

Provenance obligatoire : chaque valeur Wi-Fi conserve `status` et `source`. Une donnée absente n'est jamais remplacée par une estimation, ni traitée comme une preuve contraire.

## 2. Règles de diagnostic

Le moteur produit :

- un `diagnostic_status` : `conclusive` ou `inconclusive` ;
- un `conclusion_code` ;
- un tableau `hypotheses` contenant uniquement des causes possibles ;
- un tableau `limitations` pour ce qui empêche de conclure ou réduit la portée.

Les quatre familles restent :

1. **Problème Wi-Fi** (`degradation_probable_wifi`)
2. **Problème possible sur le chemin Internet** (`degradation_probable_connexion` ou `latence_anormale`)
3. **Anomalie du serveur de mesure** (`test_invalide_ou_serveur_indisponible` ou `anomalie_probable_serveur_mesure`)
4. **Résultat non concluant** (`resultat_insuffisant`)

`resultat_insuffisant` est une conclusion et un statut, jamais une hypothèse.  
`connexion_satisfaisante` est une conclusion, pas une cause.  
`perte_de_paquets` n'est pas produite tant que l'indicateur reste non disponible.

Interdit : affirmer une coupure physique de fibre, une panne ONT, ou une défaillance interne Moov Africa.

### 2.1. État du serveur de mesure

| État | Condition | Effet |
| --- | --- | --- |
| `unavailable` | serveur injoignable, `GET /health` en échec, jeton invalide, session expirée, ou transfert descendant/montant nul | test invalide ; aucune conclusion sur la connexion |
| `degraded` | serveur joignable, mais `server_response_quality=degraded` ou réponses suspectes | hypothèse serveur prioritaire ; diagnostic réseau limité ; confiance réseau réduite |
| `ok` | serveur joignable et qualité `ok` | diagnostic normal |

### 2.2. Classification Wi-Fi

Si le RSSI est disponible :

| Classe | Condition | Usage |
| --- | --- | --- |
| `faible` | `rssi_dbm <= -75` | peut déclencher R2 |
| `intermediaire` | `-75 < rssi_dbm < -67` | ni faible, ni correct ; aucune classification automatique |
| `correct` | `rssi_dbm >= -67` | peut départager R4 |

Si le RSSI est absent : classe `inconnu`. Ce n'est pas une preuve que le Wi-Fi est bon, ni qu'il est mauvais.

Hors Wi-Fi (`not_connected_to_wifi`) : le Wi-Fi est non applicable. Ce n'est pas une donnée manquante.

### 2.3. Débits faibles

Pour le descendant :

- si `declared_download_mbps` est renseigné : faible si `download_mbps < declared_download_mbps * ratio_debit_faible` ;
- sinon : faible si `download_mbps < debit_descendant_faible_mbps`.

Pour le montant, indépendamment :

- si `declared_upload_mbps` est renseigné : faible si `upload_mbps < declared_upload_mbps * ratio_debit_faible` ;
- sinon : faible si `upload_mbps < debit_montant_faible_mbps`.

Un débit descendant déclaré n'est jamais comparé au débit montant mesuré, et inversement. Un champ déclaré vide n'est pas une preuve que l'offre est respectée.

### 2.4. Ordre d'évaluation

1. Serveur `unavailable` ou test sans transfert : R1, chemin invalide.
2. Mesures réseau minimales absentes alors que le serveur n'est pas `unavailable` : R9, `resultat_insuffisant`.
3. Serveur `degraded` : R10, hypothèse serveur prioritaire.
4. Serveur `ok` : R2 à R8, puis R9 si les causes ne peuvent pas être départagées.
5. Si aucune cause n'est retenue et que les indicateurs sont dans les plages : `connexion_satisfaisante`.

### 2.5. Règles détaillées

**R1 — Serveur `unavailable` ou test invalide**  
Si l'état du serveur est `unavailable`, conclure `test_invalide_ou_serveur_indisponible`, `diagnostic_status=inconclusive`, `hypotheses=[]`. Aucune conclusion n'est tirée sur le Wi-Fi ni sur le chemin Internet.  
Un serveur `degraded` n'entre pas dans R1.

**R2 — Wi-Fi probable**  
Si le serveur est `ok`, l'état de connexion est `connected`, le RSSI est `faible`, et au moins un débit est faible, alors hypothèse `degradation_probable_wifi`.  
Un RSSI `intermediaire` ne déclenche pas R2.  
Un RSSI `correct` n'en fait pas l'hypothèse principale.

**R3 — Wi-Fi indisponible ou intermédiaire**  
Si le RSSI ou l'état Wi-Fi manque, le moteur continue avec les mesures réseau. Il n'invente pas un signal. L'absence de Wi-Fi n'est pas une preuve que le Wi-Fi est correct.  
Si le débit est faible et que le Wi-Fi est `inconnu` ou `intermediaire`, R4 ne s'applique pas. Le résultat reste `resultat_insuffisant`, sauf si une autre règle indépendante suffit, ce qui n'est pas le cas pour départager Wi-Fi et chemin Internet.  
Hors Wi-Fi, R3 ne s'applique pas : R4 peut s'appliquer.

**R4 — Chemin Internet possible**  
Si le serveur est `ok`, si le Wi-Fi est `correct` **ou** si le terminal n'est pas en Wi-Fi, et si au moins un débit est faible, alors hypothèse `degradation_probable_connexion`.  
Le libellé reste « possible ». Un seul serveur ne permet pas le cas B du dossier.  
Décision de Martial : un RSSI `correct` permet d'écarter plus facilement la piste Wi-Fi et d'émettre R4. Il n'ajoute **aucun** bonus de confiance à `degradation_probable_connexion`. Un bon signal Wi-Fi n'est pas une preuve positive d'un problème sur le chemin Internet. S4 et S12 restent à `0.35`.

**R5 — Latence**  
Si le serveur est `ok` et si la latence médiane dépasse `seuil_latence_elevee_ms`, alors hypothèse `latence_anormale`.  
La variation HTTP peut ajouter un appoint de `+0.04` à cette hypothèse seulement. Elle ne crée pas R5.

**R6 — Variation HTTP**  
Appoint seulement. Une variation élevée sans autre anomalie n'émet aucune hypothèse de cause. Elle peut apparaître dans `limitations` (`variation_http_elevee_appoint`).

**R7 — Historique**  
Si au moins `historique_min_tests` tests récents du même abonné montrent la même famille qu'une hypothèse déjà émise, cette hypothèse reçoit `+0.08`. Un historique absent n'est pas une contradiction. Un historique contradictoire retire `0.08`.

**R8 — Débits déclarés**  
Appliquer 2.3 séparément au descendant et au montant. Si un sens n'a pas de valeur déclarée, utiliser le seuil absolu de prototype pour ce sens et ajouter la limitation `offre_declaree_incomplete` ou `offre_non_renseignee`. Ne jamais écrire « inférieur à votre offre Moov ».

**R9 — Non concluant**  
`diagnostic_status=inconclusive` et `conclusion_code=resultat_insuffisant` si :

- les mesures minimales manquent ;
- le Wi-Fi est `inconnu` ou `intermediaire` alors qu'un débit est faible ;
- deux hypothèses de cause ont des confiances dont l'écart est `< 0.08` ;
- la meilleure confiance de cause est `< 0.35`.

À `0.35`, la conclusion peut être `conclusive` si aucune autre condition de R9 ne s'applique.  
Les causes encore étayées restent dans `hypotheses`. `resultat_insuffisant` n'y figure pas.  
Exemple S15 : l'hypothèse `latence_anormale` peut rester dans `hypotheses` avec une confiance de `0.45`, tandis que la conclusion globale reste `resultat_insuffisant` parce que les causes ne peuvent pas être départagées.

**R10 — Serveur `degraded`**  
Si l'état du serveur est `degraded`, l'hypothèse prioritaire est `anomalie_probable_serveur_mesure`.  
`diagnostic_status=inconclusive` pour la connexion de l'abonné.  
Les hypothèses réseau, si elles sont encore calculées, reçoivent le malus serveur dégradé et ne deviennent pas la conclusion.  
R10 ne s'applique pas si le serveur est `unavailable` : ce cas relève de R1.

## 3. Seuils initiaux proposés

Ces valeurs servent au prototype. Elles sont configurables. Elles ne sont pas des seuils contractuels Moov.

| Paramètre | Valeur initiale | Justification |
| --- | --- | --- |
| `seuil_rssi_faible_dbm` | `-75` | `rssi <= -75` : classe faible |
| `seuil_rssi_confort_dbm` | `-67` | `rssi >= -67` : classe correcte |
| intervalle intermédiaire | `-75 < rssi < -67` | ni faible, ni correct |
| `seuil_liaison_faible_mbps` | `20` | corroboration radio, même groupe que le RSSI |
| `debit_descendant_faible_mbps` | `5` | seuil absolu si le descendant déclaré est absent |
| `debit_montant_faible_mbps` | `1` | seuil absolu si le montant déclaré est absent |
| `ratio_debit_faible` | `0.5` | appliqué séparément à chaque sens déclaré |
| `seuil_latence_elevee_ms` | `80` | latence HTTP de prototype |
| `seuil_variation_http_elevee_ms` | `25` | appoint seulement |
| `historique_min_tests` | `3` | même famille |
| `plafond_confiance` | `0.82` | un test téléphone n'atteint pas la certitude |
| `plancher_confiance_utile` | `0.35` | si la meilleure cause est `< 0.35`, conclusion `resultat_insuffisant` |
| `ecart_hypotheses_inseparables` | `0.08` | en dessous, causes non départagées |

Renseignement des débits souscrits, plus tard, déclaratif et non vérifié :

- `declared_download_mbps`
- `declared_upload_mbps`
- `subscription_info_verified=false`

## 4. Hypothèses multiples, confiance, explications, recommandations

### 4.1. Hypothèses multiples

`hypotheses` ne contient que des causes possibles : Wi-Fi, chemin Internet, latence, serveur de mesure.  
La conclusion reprend la cause unique suffisamment étayée. Si deux causes restent trop proches, la conclusion devient `resultat_insuffisant` et les deux causes restent listées.

### 4.2. Formule de confiance définitive

Tous les calculs utilisent deux décimales. Le résultat est borné dans `[0.10, 0.82]`.

#### A. Chemin des tests invalides — séparé

Applicable uniquement si R1 s'applique.

1. Base `0.70`.
2. `+0.10` si au moins deux signaux d'invalidité parmi : serveur injoignable, transfert absent, session ou jeton invalide.
3. Borner dans `[0.10, 0.82]`.
4. Ne pas appliquer les bonus ni les malus du diagnostic de connexion.
5. `hypotheses=[]`. La confiance porte sur le constat d'invalidité, pas sur une cause de connexion.

#### B. Chemin serveur `degraded`

1. Hypothèse serveur : base `0.40`. Pas de `+0.05`, car le serveur n'est pas `ok`.
2. Les signaux serveur appartiennent à un seul groupe : ils ne s'additionnent pas entre eux.
3. Une hypothèse réseau éventuellement calculée reçoit `-0.20`, plus les autres malus applicables, puis est bornée. Elle ne devient pas la conclusion.
4. Confiance du diagnostic = confiance de l'hypothèse serveur.

#### C. Chemin serveur `ok` — confiance d'une hypothèse de cause

Une hypothèse n'est émise que si sa règle d'émission est entièrement vraie.

1. Base `0.40`.
2. Groupes comptés au plus une fois :
   - **G_radio** `+0.12` : uniquement pour `degradation_probable_wifi`, si la vitesse de liaison est disponible et `< 20`. Le RSSI a déjà servi à émettre R2. La bande n'ajoute rien.
   - **G_debit** : descendant et montant sont corrélés. Un second débit faible n'ajoute aucun bonus.
   - **G_temps** `+0.04` : uniquement pour `latence_anormale`, si la variation HTTP est disponible et `> 25`. La variation ne crée pas l'hypothèse.
   - **G_historique** `+0.08` : au moins 3 tests récents de la même famille.
   - **G_qualite** `+0.05` : serveur `ok` et présence simultanée du descendant, du montant et de la latence.
3. Malus :
   - **M_un_serveur** `-0.10` : uniquement pour `degradation_probable_connexion`, si un seul serveur a été utilisé.
   - **M_historique_contraire** `-0.08` : historique contradictoire.
   - Aucun bonus n'est ajouté à `degradation_probable_connexion` pour un RSSI `correct`.
   - `M_wifi_absent` n'existe pas : R4 n'émet pas d'hypothèse de chemin Internet lorsque le Wi-Fi est inconnu. Ce malus serait inatteignable.
4. Borner dans `[0.10, 0.82]`.
5. Si la meilleure cause a une confiance `< 0.35`, conclusion `resultat_insuffisant`. Une confiance égale à `0.35` reste utilisable.

Donnée absente ≠ preuve contraire :

- RSSI absent : ni R2, ni classe `correct` ;
- RSSI intermédiaire : ni R2, ni classe `correct` ;
- débit déclaré absent : seuil absolu pour ce sens seulement ;
- historique absent : pas de bonus, pas de malus ;
- hors Wi-Fi : le Wi-Fi est non applicable ;
- RSSI `correct` : condition d'émission de R4, pas un bonus de confiance pour le chemin Internet.

#### D. Confiance de `connexion_satisfaisante`

Applicable seulement si serveur `ok`, débits et latence présents, aucun débit faible, latence non élevée.

1. Base `0.40`.
2. `+0.12` si le RSSI est `correct`. Hors Wi-Fi ou RSSI inconnu : pas de bonus, pas de malus.
3. `+0.05` si le test est complet.
4. La variation HTTP élevée n'enlève pas cette conclusion ; elle ajoute une limitation.
5. Borner dans `[0.10, 0.82]`.

#### E. Confiance du diagnostic

- test invalide : confiance du chemin A ;
- serveur `degraded` : confiance de l'hypothèse serveur ;
- `connexion_satisfaisante` : confiance du chemin D ;
- une seule cause conclusive : confiance de cette hypothèse ;
- `resultat_insuffisant` avec hypothèses encore listées : confiance de la meilleure hypothèse listée ;
- `resultat_insuffisant` sans hypothèse : `0.20`.

### 4.3. Éléments justificatifs

Chaque hypothèse liste des `evidence[]` : indicateur, valeur ou statut, seuil ou règle, provenance.  
Les `limitations[]` listent `code`, `label` et, si utile, l'indicateur manquant.

### 4.4. Recommandations contextualisées

| Contexte | Recommandation type |
| --- | --- |
| Wi-Fi probable | Se rapprocher du routeur, puis relancer un test |
| Chemin Internet possible | Relancer plus tard, signaler si cela persiste |
| Latence | Relancer, signaler si la latence reste élevée |
| Serveur `unavailable` | Réessayer ; ne pas conclure sur la connexion |
| Serveur `degraded` | Réessayer ; le diagnostic réseau reste limité |
| Non concluant | Relancer, autoriser la collecte Wi-Fi si elle était refusée |
| Satisfaisant | Aucune action urgente ; ce n'est pas une mesure officielle Moov |

## 5. Format JSON des résultats attendus

`GET /api/v1/tests/{id}/diagnosis` — contrat Phase 4, non implémenté à ce stade.

Exemple aligné sur S3, valeurs fictives :

```json
{
  "data": {
    "test_session_id": "3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210",
    "diagnostic_status": "conclusive",
    "conclusion_code": "degradation_probable_wifi",
    "conclusion_label": "Dégradation probable du Wi-Fi local",
    "confidence": 0.57,
    "engine_version": "4.0.0-proposed",
    "ruleset_version": "proposed-2026-12-30-r2",
    "packet_loss_available": false,
    "packet_loss_label": "non disponible",
    "measurement_server_status": "ok",
    "hypotheses": [
      {
        "code": "degradation_probable_wifi",
        "label": "Le signal Wi-Fi observé est faible pendant un débit bas.",
        "confidence": 0.57,
        "evidence": [
          {
            "indicator": "rssi_dbm",
            "value": -82,
            "status": "available",
            "source": "android_wifi_manager",
            "rule": "R2",
            "threshold": -75
          },
          {
            "indicator": "download_mbps",
            "value": 2.8,
            "rule": "R2",
            "threshold": 5,
            "note": "Seuil absolu de prototype, descendant déclaré non renseigné."
          },
          {
            "indicator": "link_speed_mbps",
            "value": 12,
            "rule": "G_radio",
            "threshold": 20
          }
        ]
      }
    ],
    "limitations": [
      {
        "code": "offre_non_renseignee",
        "label": "Aucun débit déclaré n'est renseigné. La comparaison à une offre n'est pas faite."
      },
      {
        "code": "un_seul_serveur",
        "label": "Un seul serveur de mesure a été utilisé."
      },
      {
        "code": "perte_de_paquets_non_disponible",
        "label": "La perte de paquets reste non disponible."
      }
    ],
    "observed_values": {
      "download_mbps": 2.8,
      "upload_mbps": 1.5,
      "rtt_ms": 40.0,
      "http_response_time_variation_ms": 6.4,
      "http_response_time_variation_label": "variation du temps de réponse HTTP",
      "wifi": {
        "available": true,
        "rssi_dbm": -82,
        "rssi_class": "faible",
        "link_speed_mbps": 12,
        "band_ghz": 2.4,
        "connection_state": "connected"
      }
    },
    "recommendations": [
      {
        "code": "wifi_rapprocher_routeur",
        "body": "Rapprochez-vous du routeur, puis relancez un test. Ce conseil porte sur le Wi-Fi local, pas sur une panne de fibre."
      }
    ],
    "disclaimer": "Mesure de bout en bout depuis le téléphone vers le serveur du prototype. Hypothèses, pas une confirmation de panne. Ce n'est pas une mesure officielle de Moov Africa. Une coupure physique de fibre ne peut pas être affirmée sans donnée opérateur."
  }
}
```

Exemple non concluant, aligné sur S5 :

```json
{
  "data": {
    "diagnostic_status": "inconclusive",
    "conclusion_code": "resultat_insuffisant",
    "confidence": 0.20,
    "hypotheses": [],
    "limitations": [
      {
        "code": "wifi_indisponible",
        "label": "Le RSSI n'est pas disponible. Cette absence n'est pas une preuve que le Wi-Fi est correct."
      },
      {
        "code": "causes_non_departagees",
        "label": "Le débit descendant est faible, mais le Wi-Fi et le chemin Internet ne peuvent pas être départagés."
      }
    ]
  }
}
```

## 6. Scénarios de test

Les entrées ci-dessous sont complètes, pour que chaque confiance soit recalculable. Les débits e2e ne sont pas des mesures Moov.

| Id | Entrées | `diagnostic_status` | `conclusion_code` | Confiance | Recommandation |
| --- | --- | --- | --- | --- | --- |
| S1 | serveur `unavailable`, health en échec, transfert nul | `inconclusive` | `test_invalide_ou_serveur_indisponible` | `0.80` | Réessayer, aucune conclusion sur la ligne |
| S2 | serveur `ok`, descendant et latence absents | `inconclusive` | `resultat_insuffisant` | `0.20` | Relancer un test complet |
| S3 | `ok`, Wi-Fi connecté, RSSI `-82`, liaison `12`, desc. `2.8`, mont. `1.5`, latence `40` | `conclusive` | `degradation_probable_wifi` | `0.57` | Se rapprocher du routeur, relancer |
| S4 | `ok`, RSSI `-55`, desc. `3.0`, mont. `2.0`, latence `30`, un serveur | `conclusive` | `degradation_probable_connexion` | `0.35` | Relancer plus tard, signaler si persistant |
| S5 | `ok`, Wi-Fi `permission_denied`, desc. `3.0`, mont. `2.0`, latence `35` | `inconclusive` | `resultat_insuffisant` | `0.20` | Autoriser la collecte Wi-Fi, relancer |
| S6 | `ok`, hors Wi-Fi, desc. `40`, mont. `10`, latence `25` | `conclusive` | `connexion_satisfaisante` | `0.45` | Aucune action urgente |
| S7 | `ok`, RSSI `-58`, desc. `45`, mont. `10`, latence `120`, variation `10` | `conclusive` | `latence_anormale` | `0.45` | Relancer, signaler si la latence reste élevée |
| S8 | `ok`, RSSI `-58`, desc. `45`, mont. `10`, latence `30`, variation `40` | `conclusive` | `connexion_satisfaisante` | `0.57` | Surveiller, sans faire de la variation HTTP un diagnostic |
| S9 | `ok`, RSSI `-80`, liaison `30`, desc. `4`, mont. `2`, latence `110` | `inconclusive` | `resultat_insuffisant` | `0.45` | Relancer ; Wi-Fi et latence restent deux causes possibles |
| S10 | `ok`, RSSI `-55`, desc. `40`, mont. `10`, latence `25`, perte non disponible | `conclusive` | `connexion_satisfaisante` | `0.57` | Afficher « perte de paquets : non disponible » |
| S11 | `ok`, offre absente, RSSI `-55`, desc. `8`, mont. `3`, latence `30` | `conclusive` | `connexion_satisfaisante` | `0.57` | Indiquer que l'offre n'est pas connue |
| S12 | `ok`, `declared_download_mbps=50`, montant déclaré absent, RSSI `-50`, desc. `10`, mont. `8`, latence `30` | `conclusive` | `degradation_probable_connexion` | `0.35` | Comparer seulement le descendant déclaré |
| S13 | mêmes entrées que S3, plus 3 tests récents Wi-Fi faible | `conclusive` | `degradation_probable_wifi` | `0.65` | Même conseil Wi-Fi |
| S14 | serveur `degraded`, health joignable, RSSI `-55`, desc. `3`, mont. `2`, latence `40` | `inconclusive` | `anomalie_probable_serveur_mesure` | `0.40` | Réessayer ; ne pas conclure sur la connexion |
| S15 | `ok`, Wi-Fi inconnu, desc. `3`, mont. `2`, latence `120` | `inconclusive` | `resultat_insuffisant` | `0.45` | Relancer ; `hypotheses` conserve `latence_anormale` à `0.45` |

S5 et S6 couvrent l'indisponibilité Wi-Fi. Aucun scénario n'attend « fibre coupée ». S10 n'attend jamais `perte_de_paquets`.  
S4 et S12 restent à `0.35` : le RSSI correct n'ajoute pas de bonus au chemin Internet.

### 6.1. Détail du calcul

| Id | Base | Paliers | Somme | Bornée | Note |
| --- | --- | --- | --- | --- | --- |
| S1 | `0.70` | `+0.10` deux signaux d'invalidité | `0.80` | `0.80` | chemin A |
| S2 | `0.20` | aucun | `0.20` | `0.20` | aucune hypothèse |
| S3 | `0.40` | `+0.12` G_radio ; `+0.05` G_qualite | `0.57` | `0.57` | G_debit non recompté |
| S4 | `0.40` | `+0.05` G_qualite ; `-0.10` M_un_serveur | `0.35` | `0.35` | pas de bonus RSSI correct ; `0.35` n'est pas `< 0.35` |
| S5 | `0.20` | aucun | `0.20` | `0.20` | R3, R4 non émise |
| S6 | `0.40` | `+0.05` test complet | `0.45` | `0.45` | hors Wi-Fi, pas de bonus RSSI |
| S7 | `0.40` | `+0.05` G_qualite | `0.45` | `0.45` | variation `10` : pas de G_temps |
| S8 | `0.40` | `+0.12` RSSI correct ; `+0.05` test complet | `0.57` | `0.57` | variation en limitation |
| S9 | Wi-Fi `0.40` ; latence `0.40` | chacun `+0.05` | `0.45` / `0.45` | `0.45` | écart `0.00 < 0.08` |
| S10 | `0.40` | `+0.12` RSSI correct ; `+0.05` test complet | `0.57` | `0.57` | perte non disponible |
| S11 | `0.40` | `+0.12` RSSI correct ; `+0.05` test complet | `0.57` | `0.57` | desc. `8 >= 5` |
| S12 | `0.40` | `+0.05` G_qualite ; `-0.10` M_un_serveur | `0.35` | `0.35` | pas de bonus RSSI correct ; desc. `10 < 25` ; mont. `8 >= 1` |
| S13 | `0.40` | `+0.12` G_radio ; `+0.05` G_qualite ; `+0.08` G_historique | `0.65` | `0.65` | sous le plafond `0.82` |
| S14 | `0.40` | aucun bonus serveur `ok` | `0.40` | `0.40` | réseau limité : `0.40 - 0.10 - 0.20 = 0.10` |
| S15 | latence `0.40` | `+0.05` G_qualite | `0.45` | `0.45` | hypothèse latence conservée à `0.45` ; conclusion `resultat_insuffisant` |
| F34 | confiance fournie `0.34` | R9 plancher | `0.34` | `0.34` | `< 0.35` → `resultat_insuffisant` |
| F35 | confiance fournie `0.35` | aucune autre condition R9 | `0.35` | `0.35` | conclusive possible |
| F36 | confiance fournie `0.36` | aucune autre condition R9 | `0.36` | `0.36` | conclusive |

### 6.2. Tests de frontière du plancher `0.35`

Ces scénarios portent uniquement sur la décision R9. Ils seront implémentés en tests unitaires avec le moteur. Les paliers actuels ne produisent pas `0.34` ni `0.36` ; le test unitaire fournit donc la confiance déjà calculée.

| Id | Confiance de la meilleure cause | Autre condition R9 | `diagnostic_status` | `conclusion_code` |
| --- | --- | --- | --- | --- |
| F34 | `0.34` | aucune | `inconclusive` | `resultat_insuffisant` |
| F35 | `0.35` | aucune | `conclusive` | conclusion de la cause |
| F36 | `0.36` | aucune | `conclusive` | conclusion de la cause |

Une confiance strictement inférieure à `0.35` entraîne `resultat_insuffisant`. À `0.35`, la conclusion peut être conclusive si aucune autre condition de R9 ne s'applique.

## 7. Emplacement du moteur

**Phase 4 :** règles dans Laravel, module `Diagnosis`, versionnées, testées unitairement.

**Plus tard :** Python pour statistiques, corrélation et prédiction. Le contrat JSON ci-dessus reste la sortie métier.

Le moteur n'est pas codé dans cette correction documentaire.

## 8. Tableau de cohérence interne

| Élément | Règle | Formule | Scénario | JSON |
| --- | --- | --- | --- | --- |
| Serveur `unavailable` | R1 | chemin A | S1 `0.80` | `hypotheses=[]`, `inconclusive` |
| Serveur `degraded` | R10 | chemin B | S14 `0.40` | conclusion serveur, réseau limité |
| Serveur `ok` | R2 à R8 | chemins C et D | S3, S4, S6, S7, S8 | diagnostic normal |
| RSSI intermédiaire | 2.2, R2, R3 | pas de classe automatique | aucun scénario ne classe `-70` en faible ou correct | `rssi_class=intermediaire` |
| Wi-Fi absent | R3 | donnée absente | S5, S15 | limitation, pas preuve contraire |
| Débits déclarés | R8, 2.3 | comparaison par sens | S11, S12 | limitation si un sens manque |
| `resultat_insuffisant` | R9 | `< 0.35` ou causes inséparables | S2, S5, S9, S15, F34 | conclusion, jamais une hypothèse |
| Variation HTTP | R6 | appoint `+0.04` seulement avec R5 | S8 | limitation, pas une cause |
| Plafond / plancher | 4.2 | `[0.10, 0.82]`, plancher utile `0.35` | S4, S12, F34, F35, F36 | `confidence` exacte |
| RSSI correct et chemin Internet | R4 | aucun bonus | S4 et S12 à `0.35` | condition d'émission, pas une preuve positive |
| S15 | R5 + R9 | latence `0.45` listée | conclusion `resultat_insuffisant` | `hypotheses` peut contenir `latence_anormale` |

## 9. Décisions de Martial après relecture finale

Validées :

1. Conception générale, quatre familles, états serveur, seuils Wi-Fi, comparaison des débits, contrat JSON.
2. Pas de bonus de confiance pour un RSSI correct sur `degradation_probable_connexion`. S4 et S12 restent à `0.35`.
3. Suppression de `M_wifi_absent`.
4. Frontières `0.34` / `0.35` / `0.36`.
5. S15 : hypothèse de latence conservée à `0.45`, conclusion `resultat_insuffisant`.

Le moteur n'est pas implémenté dans cette correction documentaire.

## 10. Addendum du 30 décembre 2026 — relecture de la PR #6

Martial a validé l'orientation du moteur, puis demandé les précisions suivantes. Elles s'appliquent à l'implémentation. Le corps des sections 1 à 9 reste la conception d'origine ; cet addendum prévaut en cas d'écart.

### 10.1. Historique contradictoire R7

Le malus `-0.08` n'est appliqué que si les trois diagnostics précédents sont tous :

- valides ;
- concluants ;
- réalisés sur le même appareil ;
- associés au même serveur de mesure ;
- datés de moins de 24 heures.

Si l'une de ces conditions manque, aucun malus historique n'est appliqué. Un historique absent n'est toujours pas une contradiction.

### 10.2. État du serveur

`unavailable` n'est jamais déduit du seul fait qu'un transfert est nul.

L'état vient d'une information explicite produite par le serveur Go pendant la mesure (`measurement_server_status`) et enregistrée avec la session, avec la provenance `go_measurement_server`.

États retenus : `ok`, `degraded`, `unavailable`, `unknown`.

Si l'information est absente ou ambiguë, l'état est `unknown`. Aucune conclusion qui dépendrait d'un serveur supposé sain n'est alors produite : le résultat est `resultat_insuffisant`.

Laravel ne réinterroge pas Go au moment du diagnostic.

### 10.3. Versions

`ruleset_version` passe à `2026-12-30-r3` pour enregistrer ces précisions.
