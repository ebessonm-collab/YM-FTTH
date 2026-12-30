<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

class HealthChecker
{
    /**
     * @return array{status: string, service: string, version: string, database: string, postgis: string}
     */
    public function check(): array
    {
        $database = 'unavailable';
        $postgis = 'unavailable';

        try {
            DB::select('select 1');
            $database = 'ok';

            $result = DB::selectOne('select PostGIS_Version() as version');
            if (is_object($result) && isset($result->version) && is_string($result->version) && $result->version !== '') {
                $postgis = 'ok';
            }
        } catch (Throwable) {
            $database = $database === 'ok' ? 'ok' : 'unavailable';
            $postgis = 'unavailable';
        }

        $healthy = $database === 'ok' && $postgis === 'ok';

        return [
            'status' => $healthy ? 'ok' : 'degraded',
            'service' => 'moov-connect-ai-api',
            'version' => (string) config('moov.app_version'),
            'database' => $database,
            'postgis' => $postgis,
        ];
    }
}
