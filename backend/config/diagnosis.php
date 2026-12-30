<?php

return [
    'engine_version' => env('DIAGNOSIS_ENGINE_VERSION', '4.0.0'),
    'ruleset_version' => env('DIAGNOSIS_RULESET_VERSION', '2026-12-30-r3'),
    'disclaimer' => 'Mesure de bout en bout depuis le téléphone vers le serveur du prototype. Hypothèses, pas une confirmation de panne. Ce n\'est pas une mesure officielle de Moov Africa. Une coupure physique de fibre ne peut pas être affirmée sans donnée opérateur.',
    'thresholds' => [
        'seuil_rssi_faible_dbm' => (int) env('DIAGNOSIS_SEUIL_RSSI_FAIBLE_DBM', -75),
        'seuil_rssi_confort_dbm' => (int) env('DIAGNOSIS_SEUIL_RSSI_CONFORT_DBM', -67),
        'seuil_liaison_faible_mbps' => (int) env('DIAGNOSIS_SEUIL_LIAISON_FAIBLE_MBPS', 20),
        'debit_descendant_faible_mbps' => env('DIAGNOSIS_DEBIT_DESCENDANT_FAIBLE_MBPS', '5.00'),
        'debit_montant_faible_mbps' => env('DIAGNOSIS_DEBIT_MONTANT_FAIBLE_MBPS', '1.00'),
        'ratio_debit_faible' => env('DIAGNOSIS_RATIO_DEBIT_FAIBLE', '0.50'),
        'seuil_latence_elevee_ms' => env('DIAGNOSIS_SEUIL_LATENCE_ELEVEE_MS', '80.00'),
        'seuil_variation_http_elevee_ms' => env('DIAGNOSIS_SEUIL_VARIATION_HTTP_ELEVEE_MS', '25.00'),
        'historique_min_tests' => (int) env('DIAGNOSIS_HISTORIQUE_MIN_TESTS', 3),
        'plafond_confiance' => env('DIAGNOSIS_PLAFOND_CONFIANCE', '0.82'),
        'plancher_confiance' => env('DIAGNOSIS_PLANCHER_CONFIANCE', '0.10'),
        'plancher_confiance_utile' => env('DIAGNOSIS_PLANCHER_CONFIANCE_UTILE', '0.35'),
        'ecart_hypotheses_inseparables' => env('DIAGNOSIS_ECART_HYPOTHESES_INSEPARABLES', '0.08'),
    ],
];
