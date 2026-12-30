<?php

use App\Support\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::fallback(function () {
    return ApiResponse::error(
        'not_found',
        'Cette ressource est introuvable.',
        404,
    );
});
