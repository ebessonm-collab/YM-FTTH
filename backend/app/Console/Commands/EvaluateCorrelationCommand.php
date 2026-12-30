<?php

namespace App\Console\Commands;

use App\Jobs\CorrelateZoneWindowJob;
use App\Models\GeographicZone;
use App\Modules\Correlation\CorrelationSettings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class EvaluateCorrelationCommand extends Command
{
    protected $signature = 'correlation:evaluate
        {--zone= : Identifiant de zone, sinon toutes les zones}
        {--evaluated-at= : Instant UTC d\'évaluation}
        {--force : Ignorer l\'intervalle d\'évaluation}';

    protected $description = 'Évalue la corrélation collective par zone et met à jour les épisodes candidats';

    public function handle(): int
    {
        $settings = CorrelationSettings::current();
        $interval = max(1, (int) $settings['evaluation_interval_minutes']);
        $forced = (bool) $this->option('force') || $this->option('evaluated-at') || $this->option('zone');

        if (! $forced) {
            $last = Cache::get('correlation:last_evaluation_at');
            if (is_string($last) && CarbonImmutable::parse($last)->utc()->gt(now('UTC')->subMinutes($interval))) {
                $this->info('Intervalle d\'évaluation non écoulé.');

                return self::SUCCESS;
            }
        }

        $evaluatedAt = $this->option('evaluated-at')
            ? CarbonImmutable::parse((string) $this->option('evaluated-at'))->utc()->toIso8601String()
            : now('UTC')->toIso8601String();

        $zones = GeographicZone::query()
            ->when($this->option('zone'), fn ($query) => $query->whereKey($this->option('zone')))
            ->orderBy('code')
            ->pluck('id');

        foreach ($zones as $zoneId) {
            CorrelateZoneWindowJob::dispatchSync((string) $zoneId, $evaluatedAt);
        }

        if (! $forced) {
            Cache::put('correlation:last_evaluation_at', $evaluatedAt, now()->addDay());
        }

        $this->info('Évaluation de corrélation terminée pour '.$zones->count().' zone(s).');

        return self::SUCCESS;
    }
}
