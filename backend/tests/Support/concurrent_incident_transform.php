<?php

use App\Models\Alert;
use App\Models\User;
use App\Modules\Incidents\IncidentService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$user = User::query()->with(['roles.permissions', 'profile'])->findOrFail((int) $argv[1]);
$alert = Alert::query()->findOrFail($argv[2]);
$response = app(IncidentService::class)->transform($user, $alert, 'Incident concurrent', null);

fwrite(STDOUT, (string) $response->getStatusCode());
