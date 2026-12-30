<?php

namespace App\Jobs;

use App\Modules\Correlation\AlertEpisodeService;
use App\Modules\Correlation\CorrelationEngine;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CorrelateZoneWindowJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $zoneId,
        public readonly ?string $evaluatedAt = null,
    ) {}

    public function handle(CorrelationEngine $engine, AlertEpisodeService $episodes): void
    {
        $at = $this->evaluatedAt === null ? null : CarbonImmutable::parse($this->evaluatedAt)->utc();
        $episodes->applyWindow($engine->evaluateWindow($this->zoneId, $at));
    }
}
