<?php

use App\Jobs\CorrelateZoneWindowJob;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$zoneId = $argv[1] ?? '';
$evaluatedAt = $argv[2] ?? '';

CorrelateZoneWindowJob::dispatchSync($zoneId, $evaluatedAt);

fwrite(STDOUT, 'ok');
