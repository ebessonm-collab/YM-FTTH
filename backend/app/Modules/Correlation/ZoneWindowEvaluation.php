<?php

namespace App\Modules\Correlation;

final class ZoneWindowEvaluation
{
    public function __construct(
        public readonly ZoneEvaluationResult $real,
        public readonly ZoneEvaluationResult $simulated,
    ) {}
}
