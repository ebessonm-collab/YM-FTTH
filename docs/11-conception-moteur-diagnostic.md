# Conception du moteur de diagnostic intelligent — Phase 4

**Statut :** conception à valider par Martial. Aucun code du moteur n'est écrit dans cette étape.  
**Décision d'emplacement :** règles dans Laravel d'abord, conformément à la décision Phase 1.  
**Références :** [dossier de lancement](00-dossier-de-lancement.md) document 5, [décisions post-Phase 3](05-ambiguites-et-risques.md), [contrats API](04-contrats-api.md).

Ce document propose les règles, indicateurs, seuils, scénarios et format de résultat. Les seuils sont des valeurs initiales de prototype, paramétrables. Ils ne sont pas des valeurs officielles de Moov Africa. Aucune offre réelle d'abonné n'est inventée.

## 1. Indicateurs utilisés

Un test mobile mesure le chemin de bout en bout : Wi-Fi ou autre accès local, équipement de l'abonné, réseau jusqu'au serveur de mesure du prototype. Il ne voit pas l'état interne de la fibre, de l'ONT ou du réseau opérateur.

| Indicateur | Source | Fiabilité pour le diagnostic | Limites |
| --- | --- | --- | --- |
| Débit descendant | Transfert HTTP réel vers le serveur Go | Bonne pour le débit observé pendant le test | Dépend du Wi-Fi, de la charge locale, de la durée courte du test et du serveur |
| Débit montant | Envoi HTTP réel vers le serveur Go | Bonne pour le débit observé pendant le test | Mêmes limites ; souvent plus sensible à la charge locale |
| Latence | Médiane des temps de réponse HTTP `/ping` | Utile comme ordre de grandeur | Inclut le temps applicatif HTTP, pas seulement le RTT ICMP |
| Variation du temps de réponse HTTP | Moyenne des écarts absolus entre temps de réponse HTTP successifs | Indicateur complémentaire seulement | Ce n'est pas un jitter réseau au sens strict. Une valeur élevée n'autorise pas, seule, une conclusion |
| Perte de paquets | Aucune mesure fiable avec HTTP/TCP | Non utilisée | Reste **non disponible**. Jamais déduite des échanges HTTP/TCP |
| RSSI Wi-Fi | Android `WifiManager`, si disponible | Utile pour une hypothèse Wi-Fi | Absent hors Wi-Fi, permission refusée, ou valeur Android invalide |
| Vitesse de liaison Wi-Fi | Android, si disponible | Complément du RSSI | Débit radio négocié, pas le débit Internet |
| Bande ou fréquence | Android, si disponible | Contexte Wi-Fi | 2,4 GHz souvent plus encombré ; ce n'est pas une preuve de panne |
| État de connexion | `ConnectivityManager` | Distingue Wi-Fi, hors Wi-Fi, inconnu | Un test hors Wi-Fi reste diagnostiquable, avec d'autres règles |
| Historique de l'abonné | Sessions précédentes du même compte | Renforce ou affaiblit une hypothèse | Un seul test isolé reste peu conclusif |
| État du serveur de mesure | `GET /health`, qualité de réponse, session | Détecte un test invalide ou un serveur dégradé | Un serveur local de prototype n'est pas un serveur Moov |
| Débit souscrit déclaré | Profil abonné, champ déclaratif | Utile seulement s'il est renseigné | Non vérifié auprès de Moov Africa. S'il manque, le moteur ne compare pas à une offre |

Provenance obligatoire : chaque valeur Wi-Fi conserve `status` et `source`. Un champ `available=false` n'est jamais remplacé par une estimation.

## 2. Règles de diagnostic

Le moteur produit une conclusion principale et, si besoin, plusieurs hypothèses. Il distingue impérativement :

1. **Problème Wi-Fi** (`degradation_probable_wifi`)
2. **Problème possible sur le chemin Internet** (`degradation_probable_connexion` ou `latence_anormale`)
3. **Anomalie du serveur de mesure** (`test_invalide_ou_serveur_indisponible`)
4. **Résultat non concluant** (`resultat_insuffisant`)

Catégories complémentaires du dossier, utilisées seulement si les preuves existent :

- `connexion_satisfaisante`
- `perte_de_paquets` : **non produite** tant que la perte de paquets reste non disponible

Interdit : affirmer une coupure physique de fibre, une panne ONT, ou une défaillance interne Moov Africa. Sans donnée opérateur, le moteur s'arrête à « chemin Internet possible » ou « non concluant ».

### 2.1. Ordre d'évaluation

1. Session incomplète, serveur injoignable, jeton invalide, transfert nul : `test_invalide_ou_serveur_indisponible`.
2. Mesures réseau minimales absentes (débits ou latence) : `resultat_insuffisant`.
3. Serveur de mesure dégradé ou réponses incohérentes : hypothèse serveur, confiance plafonnée.
4. Wi-Fi connecté et signal faible, avec débit observé faible : hypothèse Wi-Fi.
5. Wi-Fi correct ou indisponible, débit faible ou latence élevée : hypothèse chemin Internet possible, jamais fibre coupée.
6. Latence élevée avec débit encore correct : `latence_anormale`, à investiguer.
7. Indicateurs dans les plages initiales, serveur sain : `connexion_satisfaisante`, avec disclaimer.
8. Signaux contradictoires, Wi-Fi manquant et débit seulement un peu bas, historique insuffisant : `resultat_insuffisant` ou plusieurs hypothèses de faible confiance.

### 2.2. Règles détaillées

**R1 — Test invalide ou serveur indisponible**  
Si `GET /health` du serveur échoue, si le téléchargement ou l'envoi n'a transféré aucune donnée, ou si `server_response_quality` n'est pas `ok`, conclure `test_invalide_ou_serveur_indisponible`. Ne pas attribuer la cause au Wi-Fi ni à la fibre.

**R2 — Wi-Fi probable**  
Si l'état de connexion est `connected` **et** le RSSI est disponible **et** `rssi_dbm <= seuil_rssi_faible` **et** le débit descendant est sous le seuil applicable, alors hypothèse `degradation_probable_wifi`.  
Si la vitesse de liaison est aussi très basse, la confiance augmente.  
Si le RSSI est bon et le débit faible, le Wi-Fi n'est pas l'hypothèse principale.

**R3 — Wi-Fi indisponible**  
Si le RSSI ou l'état Wi-Fi manque, le moteur continue avec les mesures réseau. Il n'invente pas un signal. La confiance des hypothèses Wi-Fi est nulle. Une dégradation peut rester `resultat_insuffisant` si le Wi-Fi était nécessaire pour départager.

**R4 — Chemin Internet possible**  
Si le Wi-Fi est correct (RSSI disponible et au-dessus du seuil de confort) **ou** si le terminal n'est pas en Wi-Fi, **et** si le débit est faible sur ce serveur, alors hypothèse `degradation_probable_connexion`.  
Le libellé reste « possible ». Un seul serveur ne permet pas le cas B du dossier (« plusieurs serveurs »).

**R5 — Latence**  
Si la latence médiane dépasse `seuil_latence_elevee_ms` alors que le débit n'est pas effondré, conclusion ou hypothèse `latence_anormale`. La variation HTTP peut renforcer légèrement cette hypothèse, sans la créer seule.

**R6 — Variation HTTP**  
Utilisée uniquement comme appoint. Une variation élevée sans autre anomalie donne au plus une hypothèse faible `stabilite_a_surveiller`, jamais un diagnostic principal.

**R7 — Historique**  
Si au moins `historique_min_tests` tests récents du même abonné montrent la même famille d'anomalie, la confiance augmente d'un palier, sans dépasser le plafond. Un historique contradictoire baisse la confiance.

**R8 — Offre déclarée**  
Si `declared_download_mbps` est renseigné, le débit faible se juge d'abord par rapport à ce débit déclaré, avec le ratio `ratio_debit_faible`. Sinon, le moteur utilise les seuils absolus de prototype **et** indique que l'offre n'est pas connue. Il n'invente pas un débit souscrit.

**R9 — Non concluant**  
Si les preuves se contredisent, si un indicateur clé manque, ou si le serveur n'est que partiellement observé, conclure `resultat_insuffisant` plutôt qu'une cause unique.

## 3. Seuils initiaux proposés

Ces valeurs servent au prototype. Elles sont configurables (`diagnosis_settings` / variables d'environnement). Elles devront être révisées après des mesures réelles sur le réseau de démonstration. Elles ne sont pas des seuils contractuels Moov.

| Paramètre | Valeur initiale | Justification |
| --- | --- | --- |
| `seuil_rssi_faible_dbm` | `-75` | En dessous, beaucoup de terminaux Wi-Fi deviennent instables. Règle d'ingénierie courante, pas une norme Moov |
| `seuil_rssi_confort_dbm` | `-67` | Au-dessus, le Wi-Fi est considéré correct pour départager les hypothèses |
| `seuil_liaison_faible_mbps` | `20` | Liaison radio très basse, complémentaire du RSSI |
| `debit_descendant_faible_mbps` | `5` | Seuil absolu de prototype si l'offre déclarée est absente. Volontairement prudent |
| `debit_montant_faible_mbps` | `1` | Même logique, usage montant souvent plus bas |
| `ratio_debit_faible` | `0.5` | Si l'abonné a déclaré un débit, un résultat sous 50 % de ce débit déclaré est « faible » pour le prototype |
| `seuil_latence_elevee_ms` | `80` | Latence HTTP de prototype jugée élevée vers le serveur de démo local ou régional. À recalibrer selon l'hébergement réel du serveur |
| `seuil_variation_http_elevee_ms` | `25` | Appoint seulement. Une variation HTTP n'est pas un jitter réseau |
| `historique_min_tests` | `3` | Évite de surinterpréter un test unique |
| `plafond_confiance` | `0.82` | Un test téléphone ne justifie jamais une certitude |
| `plancher_confiance_utile` | `0.35` | En dessous, la conclusion bascule vers `resultat_insuffisant` sauf test invalide |

Renseignement du débit souscrit :

- le profil Phase 2 a déjà `declared_offer_label`, non vérifié ;
- pour le moteur, ajouter plus tard `declared_download_mbps` et `declared_upload_mbps`, saisis par l'abonné, `subscription_info_verified=false` ;
- tant que ces champs sont vides, aucune phrase du type « inférieur à votre offre Moov » n'est produite.

## 4. Hypothèses multiples, confiance, explications, recommandations

### 4.1. Hypothèses multiples

Le moteur n'est pas forcé de choisir une cause unique. Exemple : RSSI faible **et** latence élevée → deux hypothèses, Wi-Fi et latence, avec confiances distinctes. La conclusion principale est celle de plus forte confiance, sauf si l'écart est faible : dans ce cas `resultat_insuffisant` avec les deux hypothèses listées.

### 4.2. Calcul de confiance

Méthode proposée, déterministe et explicable :

1. Partir de `0.40` si une règle principale s'applique, sinon `0.20`.
2. `+0.12` si un second indicateur indépendant va dans le même sens (ex. RSSI faible et vitesse de liaison faible).
3. `+0.08` si l'historique récent confirme.
4. `+0.05` si le serveur de mesure est sain et le test complet.
5. `-0.15` si le Wi-Fi manque alors que l'hypothèse Wi-Fi serait utile pour départager.
6. `-0.10` si un seul serveur a été utilisé et que l'hypothèse porte sur le chemin Internet.
7. `-0.20` si le serveur de mesure est suspect.
8. Borner entre `0.10` et `plafond_confiance`.
9. Si la confiance de la meilleure hypothèse est `< plancher_confiance_utile` et que le test n'est pas invalide, conclusion `resultat_insuffisant`.

La confiance d'une hypothèse et la confiance globale du diagnostic sont toutes deux renvoyées. Aucune n'atteint `1.0`.

### 4.3. Éléments justificatifs

Chaque hypothèse liste des `evidence[]` :

- indicateur ;
- valeur observée ou statut d'indisponibilité ;
- seuil ou règle appliquée ;
- provenance.

Exemple : `rssi_dbm=-81`, seuil `-75`, source `android_wifi_manager`.

### 4.4. Recommandations contextualisées

| Contexte | Recommandation type |
| --- | --- |
| Wi-Fi probable | Se rapprocher du routeur, tester en 5 GHz si disponible, limiter les obstacles, relancer un test |
| Chemin Internet possible | Relancer le test plus tard, vérifier si d'autres appareils sont lents, proposer un signalement si cela persiste |
| Latence | Éviter les usages temps réel pendant le test, relancer, signaler si la latence reste élevée |
| Serveur de mesure | Réessayer ; ne pas conclure à une panne de la connexion de l'abonné |
| Non concluant | Relancer dans d'autres conditions, activer la collecte Wi-Fi si elle était refusée, ne pas tirer de conclusion |
| Satisfaisant | Aucune action urgente ; le résultat n'est pas une mesure officielle Moov |

Les recommandations restent des conseils. Elles ne déclenchent pas un incident.

## 5. Format JSON des résultats attendus

`GET /api/v1/tests/{id}/diagnosis` — contrat Phase 4, non implémenté à ce stade.

```json
{
  "data": {
    "test_session_id": "3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210",
    "conclusion_code": "degradation_probable_wifi",
    "conclusion_label": "Dégradation probable du Wi-Fi local",
    "confidence": 0.67,
    "engine_version": "4.0.0-proposed",
    "ruleset_version": "proposed-2026-12-30",
    "packet_loss_available": false,
    "packet_loss_label": "non disponible",
    "hypotheses": [
      {
        "code": "degradation_probable_wifi",
        "label": "Le signal Wi-Fi observé est faible pendant un débit descendant bas.",
        "confidence": 0.67,
        "evidence": [
          {
            "indicator": "rssi_dbm",
            "value": -81,
            "status": "available",
            "source": "android_wifi_manager",
            "rule": "R2",
            "threshold": -75
          },
          {
            "indicator": "download_mbps",
            "value": 3.2,
            "rule": "R2",
            "threshold": 5,
            "note": "Seuil absolu de prototype, offre souscrite non renseignée."
          }
        ]
      },
      {
        "code": "resultat_insuffisant",
        "label": "Un seul serveur a été utilisé ; le chemin Internet n'est pas départagé.",
        "confidence": 0.34,
        "evidence": [
          {
            "indicator": "servers_used",
            "value": 1,
            "rule": "R4"
          }
        ]
      }
    ],
    "observed_values": {
      "download_mbps": 3.2,
      "upload_mbps": 1.1,
      "rtt_ms": 42.0,
      "http_response_time_variation_ms": 6.4,
      "http_response_time_variation_label": "variation du temps de réponse HTTP",
      "wifi": {
        "available": true,
        "rssi_dbm": -81,
        "link_speed_mbps": 18,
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

Les nombres de cet exemple sont fictifs, pour illustrer le contrat.

## 6. Scénarios de test

| Id | Entrées principales | Diagnostic attendu | Confiance indicative | Recommandation |
| --- | --- | --- | --- | --- |
| S1 | Serveur `/health` en échec, pas de transfert | `test_invalide_ou_serveur_indisponible` | 0.80 | Réessayer, ne pas conclure sur la ligne |
| S2 | Débits et latence absents | `resultat_insuffisant` | 0.20 | Relancer un test complet |
| S3 | Wi-Fi connecté, RSSI `-82`, liaison `12`, descendant `2.8` | `degradation_probable_wifi` | ~0.70 | Se rapprocher du routeur, relancer |
| S4 | Wi-Fi connecté, RSSI `-55`, descendant `3.0`, un seul serveur | `degradation_probable_connexion` | ~0.52 | Relancer plus tard, signaler si persistant |
| S5 | Wi-Fi `permission_denied`, descendant `3.0`, latence `35` | `resultat_insuffisant` ou connexion possible à faible confiance | ≤ 0.45 | Autoriser la collecte Wi-Fi, relancer |
| S6 | Hors Wi-Fi (`not_connected_to_wifi`), descendant `40`, latence `25` | `connexion_satisfaisante` | ~0.60 | Aucune action urgente |
| S7 | RSSI `-58`, descendant `45`, latence `120` | `latence_anormale` | ~0.58 | Relancer, signaler si la latence reste élevée |
| S8 | Variation HTTP `40`, autres indicateurs normaux | `connexion_satisfaisante` + hypothèse faible de stabilité | globale ~0.55 | Surveiller, ne pas surinterpréter la variation HTTP |
| S9 | RSSI `-80` et latence `110`, descendant `4` | hypothèses Wi-Fi **et** latence | 0.60 / 0.50 | Traiter d'abord le Wi-Fi, puis relancer |
| S10 | `packet_loss_available=false` partout | jamais `perte_de_paquets` | — | Afficher « non disponible » |
| S11 | Offre déclarée absente, descendant `8` | pas de phrase « sous l'offre Moov » | selon autres règles | Indiquer que l'offre n'est pas connue |
| S12 | Offre déclarée `50` Mbit/s, descendant `10`, RSSI `-50` | `degradation_probable_connexion` | ~0.55 | Comparaison au débit **déclaré**, non vérifié |
| S13 | Historique : 3 tests Wi-Fi faible | même conclusion, confiance +1 palier | plafonnée à 0.82 | Même conseil Wi-Fi |
| S14 | Serveur lent, `server_response_quality=degraded`, débit bas | serveur d'abord, confiance connexion plafonnée | ≤ 0.40 pour la connexion | Réessayer, ne pas accuser la fibre |
| S15 | Mesures contradictoires, Wi-Fi inconnu | `resultat_insuffisant` | < 0.35 | Relancer dans d'autres conditions |

Les scénarios S5 et S6 couvrent l'indisponibilité Wi-Fi. Aucun scénario n'attend « fibre coupée ».

## 7. Emplacement du moteur

**Phase 4 :** règles dans Laravel, module `Diagnosis`, versionnées, testées unitairement. Laravel orchestre déjà sessions et résultats. Python n'est pas requis pour un moteur de règles explicable.

**Plus tard :** Python pourra consommer les mêmes indicateurs pour statistiques, corrélation (Phase 6) et prédiction (Phase 8). Le contrat JSON ci-dessus reste la sortie métier. FastAPI seulement si un appel interne devient nécessaire.

Préparation sans coder le moteur maintenant :

- conserver `diagnosis_runs`, `diagnosis_findings`, `recommendations` déjà migrés ;
- prévoir `engine_version` et `ruleset_version` ;
- garder les seuils hors du code d'interface ;
- ne pas exposer `GET /tests/{id}/diagnosis` tant que Martial n'a pas validé cette conception.

## 8. Décisions à faire valider par Martial

1. Valider les quatre familles obligatoires : Wi-Fi, chemin Internet possible, serveur de mesure, non concluant.
2. Confirmer que `perte_de_paquets` n'est pas une conclusion tant que l'indicateur reste non disponible.
3. Confirmer que la variation HTTP n'a qu'un rôle d'appoint, jamais de diagnostic principal.
4. Valider les seuils initiaux du tableau, ou en proposer d'autres, en rappelant qu'ils ne sont pas officiels Moov.
5. Valider l'ajout ultérieur de `declared_download_mbps` / `declared_upload_mbps` déclaratifs, sans invention d'offre.
6. Valider la méthode de confiance et le plafond `0.82`.
7. Valider le format JSON et les scénarios S1 à S15.
8. Confirmer Laravel comme emplacement du moteur Phase 4.
9. Autoriser ensuite le code du moteur, seulement après cette validation.

Tant que ces points ne sont pas validés, le moteur n'est pas implémenté.
