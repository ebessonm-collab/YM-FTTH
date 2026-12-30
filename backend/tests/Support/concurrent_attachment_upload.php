<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);

$token = $argv[1] ?? '';
$reportId = $argv[2] ?? '';
$bytes = base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==');
$tmp = tempnam(sys_get_temp_dir(), 'rpt');
file_put_contents($tmp, $bytes ?: '');
$upload = new UploadedFile($tmp, 'photo.jpg', 'image/jpeg', null, true);

$request = Request::create('/api/v1/reports/'.$reportId.'/attachments', 'POST', [], [], [
    'file' => $upload,
], [
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer '.$token,
]);

$response = $kernel->handle($request);
fwrite(STDOUT, $response->getStatusCode().' '.$response->getContent());
$kernel->terminate($request, $response);
@unlink($tmp);
