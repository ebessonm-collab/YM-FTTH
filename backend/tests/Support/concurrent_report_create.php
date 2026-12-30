<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);

$token = $argv[1] ?? '';
$sessionId = $argv[2] ?? '';
$category = $argv[3] ?? 'wifi';

$payload = json_encode([
    'category' => $category,
    'description' => 'Signalement concurrent de test local.',
    'test_session_id' => $sessionId,
], JSON_THROW_ON_ERROR);

$request = Request::create('/api/v1/reports', 'POST', [], [], [], [
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer '.$token,
    'CONTENT_TYPE' => 'application/json',
], $payload);

$response = $kernel->handle($request);
fwrite(STDOUT, $response->getStatusCode().' '.$response->getContent());
$kernel->terminate($request, $response);
