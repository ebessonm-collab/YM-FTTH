<?php

namespace App\Modules\Correlation;

use App\Models\TestSession;
use App\Models\UserReport;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class EligibleDataCollector
{
    /**
     * Sessions terminées dont le timestamp métier `finished_at` tombe dans [début, fin].
     *
     * @return Collection<int, TestSession>
     */
    public function sessions(string $zoneId, CarbonInterface $windowStart, CarbonInterface $windowEnd): Collection
    {
        return TestSession::query()
            ->with(['networkMeasurement', 'diagnosisRun', 'user.profile'])
            ->where('geographic_zone_id', $zoneId)
            ->where('status', 'completed')
            ->whereNotNull('finished_at')
            ->where('finished_at', '>=', $windowStart)
            ->where('finished_at', '<=', $windowEnd)
            ->orderBy('finished_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Signalements soumis dans [début, fin], hors suppressions logiques.
     *
     * @return Collection<int, UserReport>
     */
    public function reports(string $zoneId, CarbonInterface $windowStart, CarbonInterface $windowEnd): Collection
    {
        return UserReport::query()
            ->with(['user.profile', 'session', 'events'])
            ->where('geographic_zone_id', $zoneId)
            ->where('created_at', '>=', $windowStart)
            ->where('created_at', '<=', $windowEnd)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }
}
