<?php

namespace App\Modules\Correlation;

use App\Models\Alert;
use App\Models\AlertComment;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AlertQualificationService
{
    public function __construct(
        private readonly AlertPresenter $presenter,
        private readonly AlertEpisodeService $episodes,
    ) {}

    public function confirm(User $actor, Alert $alert, ?string $comment): JsonResponse
    {
        if (! Gate::forUser($actor)->allows('view', $alert)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }
        if (! Gate::forUser($actor)->allows('confirm', $alert)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        return $this->transition($actor, $alert, 'confirmee', $comment, null);
    }

    public function reject(User $actor, Alert $alert, ?string $reason, ?string $comment): JsonResponse
    {
        if (! Gate::forUser($actor)->allows('view', $alert)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }
        if (! Gate::forUser($actor)->allows('reject', $alert)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }
        if ($reason === null || trim($reason) === '') {
            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                'reason' => ['Le motif de rejet est obligatoire.'],
            ]);
        }

        return $this->transition($actor, $alert, 'rejetee', $comment, $reason);
    }

    private function transition(User $actor, Alert $alert, string $to, ?string $comment, ?string $reason): JsonResponse
    {
        try {
            $updated = DB::transaction(function () use ($actor, $alert, $to, $comment, $reason) {
                $locked = Alert::query()->whereKey($alert->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'a_qualifier') {
                    throw new AlertTransitionException('deja_qualifiee');
                }

                $from = $locked->status;
                $locked->forceFill(['status' => $to])->save();

                if (is_string($comment) && trim($comment) !== '') {
                    AlertComment::query()->create([
                        'alert_id' => $locked->id,
                        'user_id' => $actor->id,
                        'body' => $comment,
                    ]);
                }

                $this->episodes->recordEvent(
                    $locked,
                    $to === 'confirmee' ? 'alert_confirmed' : 'alert_rejected',
                    $from,
                    $to,
                    $reason === null ? [] : ['reason' => $reason],
                    $actor->id,
                );

                return $locked->fresh(['zone', 'observations', 'evidence', 'comments', 'events']);
            });
        } catch (AlertTransitionException) {
            return ApiResponse::error('conflict', 'Cette alerte a déjà été qualifiée.', 409);
        }

        AuditLogger::record(
            $to === 'confirmee' ? 'alert.confirmed' : 'alert.rejected',
            $actor,
            Alert::class,
            $updated->id,
            [
                'status' => $to,
                'zone_id' => $updated->geographic_zone_id,
            ],
        );

        return ApiResponse::success($this->presenter->present($updated, true));
    }
}
