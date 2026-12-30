<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DiagnosisFeedback;
use App\Models\DiagnosisRun;
use App\Models\TestSession;
use App\Support\ApiResponse;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FeedbackController extends Controller
{
    public function store(Request $request, string $id): JsonResponse
    {
        $session = TestSession::query()->where('id', $id)->where('user_id', $request->user()->id)->first();
        if ($session === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        $run = DiagnosisRun::query()->where('test_session_id', $session->id)->first();
        if ($run === null) {
            return ApiResponse::error('conflict', 'Le diagnostic n\'est pas encore disponible.', 409);
        }

        $validated = $request->validate([
            'rating' => ['required', 'string', Rule::in(['utile', 'partiel', 'pas_utile'])],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $feedback = DB::transaction(function () use ($run, $request, $validated) {
                return DiagnosisFeedback::query()->create([
                    'diagnosis_run_id' => $run->id,
                    'user_id' => $request->user()->id,
                    'rating' => $validated['rating'],
                    'comment' => $validated['comment'] ?? null,
                ]);
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                return ApiResponse::error('conflict', 'Un retour existe déjà pour ce diagnostic.', 409);
            }
            throw $exception;
        }

        return ApiResponse::success([
            'id' => $feedback->id,
            'test_session_id' => $session->id,
            'rating' => $feedback->rating,
            'comment' => $feedback->comment,
            'created_at' => optional($feedback->created_at)?->toIso8601String(),
        ], 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $session = TestSession::query()->where('id', $id)->where('user_id', $request->user()->id)->first();
        if ($session === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        $run = DiagnosisRun::query()->where('test_session_id', $session->id)->first();
        if ($run === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        $feedback = DiagnosisFeedback::query()
            ->where('diagnosis_run_id', $run->id)
            ->where('user_id', $request->user()->id)
            ->first();
        if ($feedback === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        return ApiResponse::success([
            'id' => $feedback->id,
            'test_session_id' => $session->id,
            'rating' => $feedback->rating,
            'comment' => $feedback->comment,
            'created_at' => optional($feedback->created_at)?->toIso8601String(),
        ]);
    }
}
