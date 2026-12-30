<?php

namespace App\Modules\Diagnosis;

final class DiagnosisEngine
{
    public function __construct(private readonly DiagnosisSettings $settings) {}

    public function diagnose(DiagnosisInput $input): DiagnosisResult
    {
        $wifi = $this->classifyWifi($input);
        $download = $this->classifyThroughput($input->downloadMbps, $input->declaredDownloadMbps, 'debit_descendant_faible_mbps');
        $upload = $this->classifyThroughput($input->uploadMbps, $input->declaredUploadMbps, 'debit_montant_faible_mbps');
        $latencyHigh = $this->latencyHigh($input);
        $variationHigh = $this->variationHigh($input);
        $complete = $this->hasMinimalMeasurements($input);
        $limitations = $this->baseLimitations($input, $wifi, $download, $upload, $variationHigh);
        $observed = $this->observedValues($input, $wifi);

        if ($input->serverStatus === 'unavailable') {
            return $this->invalidResult($input, $limitations, $observed);
        }

        if ($input->serverStatus === 'unknown' || ! in_array($input->serverStatus, ['ok', 'degraded', 'unavailable'], true)) {
            $limitations[] = $this->limitation(
                'etat_serveur_inconnu',
                'L\'état du serveur de mesure est absent ou ambigu. Aucune conclusion n\'est tirée comme si le serveur était sain.',
                'measurement_server_status',
            );

            return $this->result(
                status: 'inconclusive',
                code: 'resultat_insuffisant',
                confidence: 20,
                serverStatus: 'unknown',
                hypotheses: [],
                limitations: $limitations,
                observed: $observed,
            );
        }

        if (! $complete) {
            $limitations[] = $this->limitation('mesures_minimales_absentes', 'Les mesures minimales (débits et latence) sont incomplètes. Aucune cause n\'est retenue.');

            return $this->result(
                status: 'inconclusive',
                code: 'resultat_insuffisant',
                confidence: 20,
                serverStatus: $input->serverStatus,
                hypotheses: [],
                limitations: $limitations,
                observed: $observed,
            );
        }

        $networkHypotheses = $this->emitNetworkHypotheses($input, $wifi, $download, $upload, $latencyHigh, $variationHigh, $complete);

        if ($input->serverStatus === 'degraded') {
            return $this->degradedResult($input, $networkHypotheses, $limitations, $observed);
        }

        return $this->okResult($input, $wifi, $download, $upload, $latencyHigh, $networkHypotheses, $limitations, $observed, $complete);
    }

    /**
     * Décision R9 sur une confiance déjà calculée, pour les frontières F34 / F35 / F36.
     *
     * @return array{diagnostic_status: string, conclusion_code: string}
     */
    public function decideFromComputedConfidence(int $confidenceHundredths, bool $otherR9Condition, string $causeCode): array
    {
        $floor = $this->settings->hundredths('plancher_confiance_utile');
        if ($otherR9Condition || $confidenceHundredths < $floor) {
            return [
                'diagnostic_status' => 'inconclusive',
                'conclusion_code' => 'resultat_insuffisant',
            ];
        }

        return [
            'diagnostic_status' => 'conclusive',
            'conclusion_code' => $causeCode,
        ];
    }

    /**
     * @return array{class: string, on_wifi: bool, off_wifi: bool, rssi_available: bool}
     */
    public function classifyWifi(DiagnosisInput $input): array
    {
        $offWifi = $input->connectionState === 'not_connected'
            || $input->collectionStatus === 'not_connected_to_wifi'
            || $input->connectionStateStatus === 'not_connected_to_wifi';
        $onWifi = ! $offWifi && $input->connectionState === 'connected';
        $rssiAvailable = $input->rssiStatus === 'available' && $input->rssiDbm !== null;

        if ($offWifi) {
            return ['class' => 'non_applicable', 'on_wifi' => false, 'off_wifi' => true, 'rssi_available' => false];
        }

        if (! $rssiAvailable) {
            return ['class' => 'inconnu', 'on_wifi' => $onWifi, 'off_wifi' => false, 'rssi_available' => false];
        }

        $rssi = (int) $input->rssiDbm;
        if ($rssi <= $this->settings->int('seuil_rssi_faible_dbm')) {
            $class = 'faible';
        } elseif ($rssi >= $this->settings->int('seuil_rssi_confort_dbm')) {
            $class = 'correct';
        } else {
            $class = 'intermediaire';
        }

        return ['class' => $class, 'on_wifi' => $onWifi, 'off_wifi' => false, 'rssi_available' => true];
    }

    /**
     * @return array{present: bool, faible: bool, threshold: string|null, declared_used: bool, declared_missing: bool}
     */
    public function classifyThroughput(mixed $measured, mixed $declared, string $absoluteKey): array
    {
        if ($measured === null || $measured === '') {
            return [
                'present' => false,
                'faible' => false,
                'threshold' => null,
                'declared_used' => false,
                'declared_missing' => $declared === null || $declared === '',
            ];
        }

        $declaredMissing = $declared === null || $declared === '';
        if (! $declaredMissing) {
            $thresholdHundredths = FixedPoint::multiplyHundredths($declared, $this->settings->decimal('ratio_debit_faible'));
            $threshold = $thresholdHundredths === null ? null : FixedPoint::fromHundredths($thresholdHundredths);
            $faible = $thresholdHundredths !== null && (FixedPoint::hundredths($measured) ?? 0) < $thresholdHundredths;

            return [
                'present' => true,
                'faible' => $faible,
                'threshold' => $threshold,
                'declared_used' => true,
                'declared_missing' => false,
            ];
        }

        $threshold = $this->settings->decimal($absoluteKey);
        $faible = FixedPoint::lessThan($measured, $threshold);

        return [
            'present' => true,
            'faible' => $faible,
            'threshold' => $threshold,
            'declared_used' => false,
            'declared_missing' => true,
        ];
    }

    private function invalidResult(DiagnosisInput $input, array $limitations, array $observed): DiagnosisResult
    {
        $signals = $input->invalidSignals;
        if ($input->serverStatus === 'unavailable' && ! in_array('serveur_injoignable', $signals, true) && $signals === []) {
            $signals[] = 'serveur_injoignable';
        }

        $confidence = 70;
        if (count(array_unique($signals)) >= 2) {
            $confidence += 10;
        }
        $confidence = $this->bound($confidence);

        $limitations[] = $this->limitation('test_invalide', 'Le test est invalide. Aucune conclusion n\'est tirée sur le Wi-Fi ni sur le chemin Internet.');

        return $this->result(
            status: 'inconclusive',
            code: 'test_invalide_ou_serveur_indisponible',
            confidence: $confidence,
            serverStatus: 'unavailable',
            hypotheses: [],
            limitations: $limitations,
            observed: $observed,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $networkHypotheses
     */
    private function degradedResult(DiagnosisInput $input, array $networkHypotheses, array $limitations, array $observed): DiagnosisResult
    {
        $serverHypothesis = [
            'code' => 'anomalie_probable_serveur_mesure',
            'label' => 'Le serveur de mesure du prototype répond de façon dégradée. Le diagnostic de la connexion reste limité.',
            'confidence' => FixedPoint::asJsonNumber(40),
            'evidence' => [
                [
                    'indicator' => 'server_response_quality',
                    'value' => 'degraded',
                    'status' => 'available',
                    'source' => 'prototype_measurement',
                    'rule' => 'R10',
                    'threshold' => 'degraded',
                ],
            ],
        ];

        $limited = [];
        foreach ($networkHypotheses as $hypothesis) {
            $hundredths = FixedPoint::hundredths($hypothesis['confidence']) ?? 40;
            $hundredths = $this->bound($hundredths - 20);
            $hypothesis['confidence'] = FixedPoint::asJsonNumber($hundredths);
            $hypothesis['evidence'][] = [
                'indicator' => 'measurement_server_status',
                'value' => 'degraded',
                'status' => 'available',
                'source' => 'prototype_measurement',
                'rule' => 'R10',
                'threshold' => 'malus_serveur_degrade',
                'note' => 'Malus de 0,20. Cette hypothèse réseau ne devient pas la conclusion.',
            ];
            $limited[] = $hypothesis;
        }

        $limitations[] = $this->limitation('diagnostic_reseau_limite', 'Le serveur de mesure est dégradé. Aucune conclusion n\'est tirée sur la connexion de l\'abonné.');

        return $this->result(
            status: 'inconclusive',
            code: 'anomalie_probable_serveur_mesure',
            confidence: 40,
            serverStatus: 'degraded',
            hypotheses: array_merge([$serverHypothesis], $limited),
            limitations: $limitations,
            observed: $observed,
        );
    }

    /**
     * @param  array{class: string, on_wifi: bool, off_wifi: bool, rssi_available: bool}  $wifi
     * @param  array{present: bool, faible: bool, threshold: string|null, declared_used: bool, declared_missing: bool}  $download
     * @param  array{present: bool, faible: bool, threshold: string|null, declared_used: bool, declared_missing: bool}  $upload
     * @param  list<array<string, mixed>>  $hypotheses
     */
    private function okResult(
        DiagnosisInput $input,
        array $wifi,
        array $download,
        array $upload,
        bool $latencyHigh,
        array $hypotheses,
        array $limitations,
        array $observed,
        bool $complete,
    ): DiagnosisResult {
        $lowThroughput = ($download['faible'] ?? false) || ($upload['faible'] ?? false);
        $wifiBlocksSplit = $lowThroughput && in_array($wifi['class'], ['inconnu', 'intermediaire'], true);

        if ($wifiBlocksSplit) {
            $limitations[] = $this->limitation(
                'causes_non_departagees',
                'Le débit est faible, mais le Wi-Fi et le chemin Internet ne peuvent pas être départagés.',
            );
        }

        usort($hypotheses, fn (array $a, array $b) => (FixedPoint::hundredths($b['confidence']) ?? 0) <=> (FixedPoint::hundredths($a['confidence']) ?? 0));

        $best = $hypotheses[0] ?? null;
        $second = $hypotheses[1] ?? null;
        $bestHundredths = $best === null ? null : (FixedPoint::hundredths($best['confidence']) ?? 0);
        $gapTooSmall = $best !== null && $second !== null
            && abs($bestHundredths - (FixedPoint::hundredths($second['confidence']) ?? 0)) < $this->settings->hundredths('ecart_hypotheses_inseparables');

        if ($gapTooSmall) {
            $limitations[] = $this->limitation('causes_non_departagees', 'Deux causes restent trop proches pour être départagées.');
        }

        $belowFloor = $bestHundredths !== null && $bestHundredths < $this->settings->hundredths('plancher_confiance_utile');

        if ($hypotheses === [] && ! $lowThroughput && ! $latencyHigh) {
            $confidence = 40;
            if ($wifi['class'] === 'correct') {
                $confidence += 12;
            }
            if ($complete) {
                $confidence += 5;
            }

            return $this->result(
                status: 'conclusive',
                code: 'connexion_satisfaisante',
                confidence: $this->bound($confidence),
                serverStatus: 'ok',
                hypotheses: [],
                limitations: $limitations,
                observed: $observed,
            );
        }

        if ($wifiBlocksSplit || $gapTooSmall || $belowFloor || $hypotheses === []) {
            $confidence = $bestHundredths ?? 20;

            return $this->result(
                status: 'inconclusive',
                code: 'resultat_insuffisant',
                confidence: $this->bound($confidence === 0 ? 20 : $confidence),
                serverStatus: 'ok',
                hypotheses: $hypotheses,
                limitations: $limitations,
                observed: $observed,
            );
        }

        return $this->result(
            status: 'conclusive',
            code: (string) $best['code'],
            confidence: $bestHundredths ?? 20,
            serverStatus: 'ok',
            hypotheses: $hypotheses,
            limitations: $limitations,
            observed: $observed,
        );
    }

    /**
     * @param  array{class: string, on_wifi: bool, off_wifi: bool, rssi_available: bool}  $wifi
     * @param  array{present: bool, faible: bool, threshold: string|null, declared_used: bool, declared_missing: bool}  $download
     * @param  array{present: bool, faible: bool, threshold: string|null, declared_used: bool, declared_missing: bool}  $upload
     * @return list<array<string, mixed>>
     */
    private function emitNetworkHypotheses(
        DiagnosisInput $input,
        array $wifi,
        array $download,
        array $upload,
        bool $latencyHigh,
        bool $variationHigh,
        bool $complete,
    ): array {
        $hypotheses = [];
        $lowThroughput = ($download['faible'] ?? false) || ($upload['faible'] ?? false);
        $serverOk = $input->serverStatus === 'ok';
        $qualityBonus = $serverOk && $complete;

        if ($lowThroughput && $wifi['on_wifi'] && $wifi['class'] === 'faible') {
            $hypotheses[] = $this->wifiHypothesis($input, $download, $upload, $qualityBonus);
        }

        $wifiAllowsInternet = $wifi['class'] === 'correct' || $wifi['off_wifi'];
        if ($lowThroughput && $wifiAllowsInternet) {
            $hypotheses[] = $this->internetHypothesis($input, $download, $upload, $qualityBonus);
        }

        if ($latencyHigh) {
            $hypotheses[] = $this->latencyHypothesis($input, $variationHigh, $qualityBonus);
        }

        return $hypotheses;
    }

    /**
     * @param  array{present: bool, faible: bool, threshold: string|null, declared_used: bool, declared_missing: bool}  $download
     * @param  array{present: bool, faible: bool, threshold: string|null, declared_used: bool, declared_missing: bool}  $upload
     * @return array<string, mixed>
     */
    private function wifiHypothesis(DiagnosisInput $input, array $download, array $upload, bool $qualityBonus): array
    {
        $confidence = 40;
        $evidence = [
            [
                'indicator' => 'rssi_dbm',
                'value' => (int) $input->rssiDbm,
                'status' => 'available',
                'source' => $input->rssiSource ?? 'android_wifi_manager',
                'rule' => 'R2',
                'threshold' => $this->settings->int('seuil_rssi_faible_dbm'),
            ],
        ];
        $evidence = array_merge($evidence, $this->throughputEvidence($input, $download, $upload, 'R2'));

        $linkAvailable = $input->linkSpeedStatus === 'available' && $input->linkSpeedMbps !== null;
        if ($linkAvailable && (int) $input->linkSpeedMbps < $this->settings->int('seuil_liaison_faible_mbps')) {
            $confidence += 12;
            $evidence[] = [
                'indicator' => 'link_speed_mbps',
                'value' => (int) $input->linkSpeedMbps,
                'status' => 'available',
                'source' => 'android_wifi_manager',
                'rule' => 'G_radio',
                'threshold' => $this->settings->int('seuil_liaison_faible_mbps'),
            ];
        }

        $confidence = $this->applySharedAdjustments($confidence, $qualityBonus, 'wifi', $input);

        return [
            'code' => 'degradation_probable_wifi',
            'label' => 'Le signal Wi-Fi observé est faible pendant un débit bas.',
            'confidence' => FixedPoint::asJsonNumber($this->bound($confidence)),
            'evidence' => $evidence,
        ];
    }

    /**
     * @param  array{present: bool, faible: bool, threshold: string|null, declared_used: bool, declared_missing: bool}  $download
     * @param  array{present: bool, faible: bool, threshold: string|null, declared_used: bool, declared_missing: bool}  $upload
     * @return array<string, mixed>
     */
    private function internetHypothesis(DiagnosisInput $input, array $download, array $upload, bool $qualityBonus): array
    {
        $confidence = 40;
        $evidence = $this->throughputEvidence($input, $download, $upload, 'R4');
        if ($input->rssiStatus === 'available' && $input->rssiDbm !== null) {
            $evidence[] = [
                'indicator' => 'rssi_dbm',
                'value' => (int) $input->rssiDbm,
                'status' => 'available',
                'source' => $input->rssiSource ?? 'android_wifi_manager',
                'rule' => 'R4',
                'threshold' => $this->settings->int('seuil_rssi_confort_dbm'),
                'note' => 'Un RSSI correct permet d\'écarter plus facilement la piste Wi-Fi. Il n\'ajoute aucun bonus de confiance au chemin Internet.',
            ];
        } elseif ($this->classifyWifi($input)['off_wifi']) {
            $evidence[] = [
                'indicator' => 'connection_state',
                'value' => $input->connectionState ?? 'not_connected',
                'status' => $input->connectionStateStatus ?? 'available',
                'source' => 'android_connectivity_manager',
                'rule' => 'R4',
                'threshold' => 'hors_wifi',
                'note' => 'Hors Wi-Fi, le Wi-Fi est non applicable.',
            ];
        }

        $confidence = $this->applySharedAdjustments($confidence, $qualityBonus, 'connexion', $input);
        if ($input->serversUsed <= 1) {
            $confidence -= 10;
            $evidence[] = [
                'indicator' => 'servers_used',
                'value' => $input->serversUsed,
                'status' => 'available',
                'source' => 'prototype_measurement',
                'rule' => 'M_un_serveur',
                'threshold' => 1,
            ];
        }

        return [
            'code' => 'degradation_probable_connexion',
            'label' => 'Dégradation possible sur le chemin Internet. Un seul serveur ne permet pas d\'isoler le réseau opérateur.',
            'confidence' => FixedPoint::asJsonNumber($this->bound($confidence)),
            'evidence' => $evidence,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function latencyHypothesis(DiagnosisInput $input, bool $variationHigh, bool $qualityBonus): array
    {
        $confidence = 40;
        $evidence = [
            [
                'indicator' => 'rtt_ms',
                'value' => FixedPoint::asJsonNumber(FixedPoint::hundredths($input->rttMs) ?? 0),
                'status' => 'available',
                'source' => $input->rttSource ?? 'prototype_measurement',
                'rule' => 'R5',
                'threshold' => $this->settings->decimal('seuil_latence_elevee_ms'),
            ],
        ];

        if ($variationHigh) {
            $confidence += 4;
            $evidence[] = [
                'indicator' => 'http_response_time_variation_ms',
                'value' => FixedPoint::asJsonNumber(FixedPoint::hundredths($input->httpVariationMs) ?? 0),
                'status' => 'available',
                'source' => $input->variationSource ?? 'prototype_measurement',
                'rule' => 'G_temps',
                'threshold' => $this->settings->decimal('seuil_variation_http_elevee_ms'),
                'note' => 'Appoint seulement. Ce n\'est pas un jitter réseau au sens strict.',
            ];
        }

        $confidence = $this->applySharedAdjustments($confidence, $qualityBonus, 'latence', $input);

        return [
            'code' => 'latence_anormale',
            'label' => 'La latence HTTP médiane dépasse le seuil de prototype.',
            'confidence' => FixedPoint::asJsonNumber($this->bound($confidence)),
            'evidence' => $evidence,
        ];
    }

    private function applySharedAdjustments(int $confidence, bool $qualityBonus, string $family, DiagnosisInput $input): int
    {
        if ($qualityBonus) {
            $confidence += 5;
        }

        $history = $this->historyAdjustment($family, $input);
        $confidence += $history;

        return $confidence;
    }

    private function historyAdjustment(string $family, DiagnosisInput $input): int
    {
        $needed = $this->settings->int('historique_min_tests');
        if (! $input->historyEligible || count($input->recentFamilies) < $needed) {
            return 0;
        }

        $window = array_slice($input->recentFamilies, 0, $needed);
        $same = count(array_filter($window, fn (string $item) => $item === $family));
        if ($same >= $needed) {
            return 8;
        }

        $otherCause = count(array_filter(
            $window,
            fn (string $item) => in_array($item, ['wifi', 'connexion', 'latence'], true) && $item !== $family,
        ));
        if ($otherCause >= $needed) {
            return -8;
        }

        return 0;
    }

    /**
     * @param  array{present: bool, faible: bool, threshold: string|null, declared_used: bool, declared_missing: bool}  $download
     * @param  array{present: bool, faible: bool, threshold: string|null, declared_used: bool, declared_missing: bool}  $upload
     * @return list<array<string, mixed>>
     */
    private function throughputEvidence(DiagnosisInput $input, array $download, array $upload, string $rule): array
    {
        $evidence = [];
        if ($download['faible']) {
            $evidence[] = [
                'indicator' => 'download_mbps',
                'value' => FixedPoint::asJsonNumber(FixedPoint::hundredths($input->downloadMbps) ?? 0),
                'status' => 'available',
                'source' => $input->downloadSource ?? 'prototype_measurement',
                'rule' => $rule,
                'threshold' => $download['threshold'],
                'note' => $download['declared_used']
                    ? 'Comparaison au débit descendant déclaré, non vérifié auprès de Moov Africa.'
                    : 'Seuil absolu de prototype, descendant déclaré non renseigné.',
            ];
        }
        if ($upload['faible']) {
            $evidence[] = [
                'indicator' => 'upload_mbps',
                'value' => FixedPoint::asJsonNumber(FixedPoint::hundredths($input->uploadMbps) ?? 0),
                'status' => 'available',
                'source' => $input->uploadSource ?? 'prototype_measurement',
                'rule' => $rule,
                'threshold' => $upload['threshold'],
                'note' => $upload['declared_used']
                    ? 'Comparaison au débit montant déclaré, non vérifié auprès de Moov Africa.'
                    : 'Seuil absolu de prototype, montant déclaré non renseigné.',
            ];
        }

        return $evidence;
    }

    private function latencyHigh(DiagnosisInput $input): bool
    {
        return $input->rttMs !== null && FixedPoint::greaterThan($input->rttMs, $this->settings->decimal('seuil_latence_elevee_ms'));
    }

    private function variationHigh(DiagnosisInput $input): bool
    {
        return $input->httpVariationAvailable
            && $input->httpVariationMs !== null
            && FixedPoint::greaterThan($input->httpVariationMs, $this->settings->decimal('seuil_variation_http_elevee_ms'));
    }

    private function hasMinimalMeasurements(DiagnosisInput $input): bool
    {
        return $input->downloadMbps !== null && $input->uploadMbps !== null && $input->rttMs !== null;
    }

    /**
     * @param  array{class: string, on_wifi: bool, off_wifi: bool, rssi_available: bool}  $wifi
     * @param  array{present: bool, faible: bool, threshold: string|null, declared_used: bool, declared_missing: bool}  $download
     * @param  array{present: bool, faible: bool, threshold: string|null, declared_used: bool, declared_missing: bool}  $upload
     * @return list<array<string, mixed>>
     */
    private function baseLimitations(DiagnosisInput $input, array $wifi, array $download, array $upload, bool $variationHigh): array
    {
        $limitations = [
            $this->limitation('perte_de_paquets_non_disponible', 'La perte de paquets reste non disponible.'),
            $this->limitation('un_seul_serveur', 'Un seul serveur de mesure a été utilisé.'),
        ];

        if ($download['declared_missing'] && $upload['declared_missing']) {
            $limitations[] = $this->limitation('offre_non_renseignee', 'Aucun débit déclaré n\'est renseigné. La comparaison à une offre n\'est pas faite.');
        } elseif ($download['declared_missing'] || $upload['declared_missing']) {
            $limitations[] = $this->limitation('offre_declaree_incomplete', 'Un seul sens de débit déclaré est renseigné. L\'autre sens utilise le seuil absolu de prototype.');
        }

        if ($wifi['class'] === 'inconnu') {
            $limitations[] = $this->limitation('wifi_indisponible', 'Le RSSI n\'est pas disponible. Cette absence n\'est pas une preuve que le Wi-Fi est correct.', 'rssi_dbm');
        }
        if ($wifi['class'] === 'intermediaire') {
            $limitations[] = $this->limitation('wifi_intermediaire', 'Le RSSI est intermédiaire : il n\'est classé ni faible ni correct.', 'rssi_dbm');
        }
        if ($variationHigh) {
            $limitations[] = $this->limitation('variation_http_elevee_appoint', 'La variation du temps de réponse HTTP est élevée. C\'est un appoint, pas une cause autonome.', 'http_response_time_variation_ms');
        }

        return $limitations;
    }

    /**
     * @param  array{class: string, on_wifi: bool, off_wifi: bool, rssi_available: bool}  $wifi
     * @return array<string, mixed>
     */
    private function observedValues(DiagnosisInput $input, array $wifi): array
    {
        return [
            'download_mbps' => $input->downloadMbps === null ? null : FixedPoint::asJsonNumber(FixedPoint::hundredths($input->downloadMbps) ?? 0),
            'upload_mbps' => $input->uploadMbps === null ? null : FixedPoint::asJsonNumber(FixedPoint::hundredths($input->uploadMbps) ?? 0),
            'rtt_ms' => $input->rttMs === null ? null : FixedPoint::asJsonNumber(FixedPoint::hundredths($input->rttMs) ?? 0),
            'http_response_time_variation_ms' => $input->httpVariationAvailable && $input->httpVariationMs !== null
                ? FixedPoint::asJsonNumber(FixedPoint::hundredths($input->httpVariationMs) ?? 0)
                : null,
            'http_response_time_variation_label' => 'variation du temps de réponse HTTP',
            'packet_loss_available' => false,
            'packet_loss_label' => 'non disponible',
            'wifi' => [
                'available' => $wifi['rssi_available'] || $wifi['on_wifi'],
                'rssi_dbm' => $wifi['rssi_available'] ? (int) $input->rssiDbm : null,
                'rssi_class' => $wifi['class'],
                'link_speed_mbps' => $input->linkSpeedStatus === 'available' ? $input->linkSpeedMbps : null,
                'band_ghz' => $input->bandGhz,
                'connection_state' => $wifi['off_wifi'] ? 'not_connected_to_wifi' : ($input->connectionState ?? 'unknown'),
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $hypotheses
     * @param  list<array<string, mixed>>  $limitations
     * @param  array<string, mixed>  $observed
     */
    private function result(
        string $status,
        string $code,
        int $confidence,
        string $serverStatus,
        array $hypotheses,
        array $limitations,
        array $observed,
    ): DiagnosisResult {
        return new DiagnosisResult(
            diagnosticStatus: $status,
            conclusionCode: $code,
            conclusionLabel: $this->conclusionLabel($code),
            confidenceHundredths: $this->bound($confidence),
            engineVersion: $this->settings->engineVersion,
            rulesetVersion: $this->settings->rulesetVersion,
            measurementServerStatus: $serverStatus,
            hypotheses: $hypotheses,
            limitations: $this->uniqueLimitations($limitations),
            observedValues: $observed,
            recommendations: $this->recommendations($code),
            disclaimer: $this->settings->disclaimer,
        );
    }

    private function bound(int $hundredths): int
    {
        return FixedPoint::clamp(
            $hundredths,
            $this->settings->hundredths('plancher_confiance'),
            $this->settings->hundredths('plafond_confiance'),
        );
    }

    /**
     * @return array{code: string, label: string, indicator?: string}
     */
    private function limitation(string $code, string $label, ?string $indicator = null): array
    {
        $item = ['code' => $code, 'label' => $label];
        if ($indicator !== null) {
            $item['indicator'] = $indicator;
        }

        return $item;
    }

    /**
     * @param  list<array<string, mixed>>  $limitations
     * @return list<array<string, mixed>>
     */
    private function uniqueLimitations(array $limitations): array
    {
        $seen = [];
        $unique = [];
        foreach ($limitations as $item) {
            $code = (string) $item['code'];
            if (isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;
            $unique[] = $item;
        }

        return $unique;
    }

    private function conclusionLabel(string $code): string
    {
        return match ($code) {
            'connexion_satisfaisante' => 'Connexion satisfaisante pendant ce test',
            'degradation_probable_wifi' => 'Dégradation probable du Wi-Fi local',
            'degradation_probable_connexion' => 'Dégradation possible sur le chemin Internet',
            'latence_anormale' => 'Latence anormalement élevée',
            'resultat_insuffisant' => 'Résultat insuffisant pour conclure',
            'test_invalide_ou_serveur_indisponible' => 'Test invalide ou serveur de mesure indisponible',
            'anomalie_probable_serveur_mesure' => 'Anomalie probable du serveur de mesure',
            default => 'Diagnostic de prototype',
        };
    }

    /**
     * @return list<array{code: string, body: string}>
     */
    private function recommendations(string $code): array
    {
        return match ($code) {
            'degradation_probable_wifi' => [[
                'code' => 'wifi_rapprocher_routeur',
                'body' => 'Rapprochez-vous du routeur, puis relancez un test. Ce conseil porte sur le Wi-Fi local, pas sur une panne de fibre.',
            ]],
            'degradation_probable_connexion' => [[
                'code' => 'connexion_relancer_plus_tard',
                'body' => 'Relancez un test plus tard et signalez si la dégradation persiste. Ce n\'est pas une confirmation de panne opérateur.',
            ]],
            'latence_anormale' => [[
                'code' => 'latence_relancer',
                'body' => 'Relancez un test. Signalez si la latence reste élevée. Une hypothèse n\'est pas une panne confirmée.',
            ]],
            'test_invalide_ou_serveur_indisponible' => [[
                'code' => 'serveur_reessayer',
                'body' => 'Réessayez le test. Ne concluez pas sur l\'état de votre connexion.',
            ]],
            'anomalie_probable_serveur_mesure' => [[
                'code' => 'serveur_degrade_reessayer',
                'body' => 'Réessayez le test. Le diagnostic réseau reste limité tant que le serveur de mesure est dégradé.',
            ]],
            'resultat_insuffisant' => [[
                'code' => 'relancer_test_complet',
                'body' => 'Relancez un test complet. Autorisez la collecte Wi-Fi si elle était refusée. Aucune cause unique n\'est retenue.',
            ]],
            default => [[
                'code' => 'aucune_action_urgente',
                'body' => 'Aucune action urgente. Ce n\'est pas une mesure officielle de Moov Africa.',
            ]],
        };
    }
}
