<?php

namespace App\Modules\Reports;

use App\Models\DiagnosisRun;
use App\Models\GeographicZone;
use App\Models\ReportAttachment;
use App\Models\ReportComment;
use App\Models\TestSession;
use App\Models\User;
use App\Models\UserReport;
use App\Support\ApiResponse;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ReportService
{
    public function __construct(
        private readonly ZoneResolver $zones,
        private readonly ReportEventWriter $events,
        private readonly ReportNotifier $notifier,
        private readonly ReportAccess $access,
        private readonly AttachmentGuard $attachments,
        private readonly ReportPresenter $presenter,
    ) {}

    /**
     * @param  array{category: string, description: string, test_session_id?: ?string}  $input
     */
    public function create(User $user, array $input): JsonResponse
    {
        if (! $user->hasGrantedConsent('terms')) {
            return ApiResponse::error('forbidden', 'Le consentement aux conditions d\'utilisation est requis.', 403);
        }

        $session = null;
        $snapshot = null;
        $diagnosisRunId = null;
        $suggested = null;

        if (! empty($input['test_session_id'])) {
            $session = TestSession::query()
                ->where('id', $input['test_session_id'])
                ->where('user_id', $user->id)
                ->first();
            if ($session === null) {
                return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
            }
            if ($session->status !== 'completed') {
                return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                    'test_session_id' => ['La session de test doit être terminée.'],
                ]);
            }

            $run = DiagnosisRun::query()->where('test_session_id', $session->id)->first();
            if ($run !== null) {
                $diagnosisRunId = $run->id;
                $snapshot = is_array($run->payload) && $run->payload !== [] ? $run->payload : [
                    'conclusion_code' => $run->conclusion_code,
                    'conclusion_label' => $run->conclusion_label,
                    'confidence' => $run->confidence,
                    'hypotheses' => $run->findings()->get(['code', 'label', 'confidence'])->toArray(),
                    'limitations' => $run->limitations ?? [],
                    'disclaimer' => $run->disclaimer,
                ];
                $suggested = ReportCatalog::suggestedCategory($run->conclusion_code);
            }
        }

        $zone = $this->zones->resolve($user, $session);

        try {
            $report = DB::transaction(function () use ($user, $input, $session, $snapshot, $diagnosisRunId, $zone) {
                $report = UserReport::query()->create([
                    'user_id' => $user->id,
                    'test_session_id' => $session?->id,
                    'diagnosis_run_id' => $diagnosisRunId,
                    'geographic_zone_id' => $zone['zone_id'],
                    'zone_assignment' => $zone['assignment'],
                    'category' => $input['category'],
                    'description' => $input['description'],
                    'status' => 'nouveau',
                    'subscriber_status_label' => ReportCatalog::subscriberLabel('nouveau'),
                    'priority' => 'normale',
                    'diagnosis_snapshot' => $snapshot,
                    'is_simulated' => $user->isDemo(),
                ]);

                $this->events->record($report, $user, 'created', null, 'nouveau', [
                    'zone_assignment' => $zone['assignment'],
                ]);

                $report->forceFill([
                    'status' => 'en_attente_de_qualification',
                    'subscriber_status_label' => ReportCatalog::subscriberLabel('en_attente_de_qualification'),
                ])->save();

                $this->events->record(
                    $report,
                    null,
                    'status_changed',
                    'nouveau',
                    'en_attente_de_qualification',
                );

                return $report->fresh();
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception) && $session !== null) {
                $existing = UserReport::query()
                    ->where('user_id', $user->id)
                    ->where('test_session_id', $session->id)
                    ->whereIn('status', ReportCatalog::OPEN_STATUSES)
                    ->first();

                return ApiResponse::error(
                    'conflict',
                    'Un signalement ouvert existe déjà pour cette session.',
                    409,
                    $existing ? ['existing_report_id' => [$existing->id]] : [],
                );
            }

            throw $exception;
        }

        $this->notifier->notify(
            $report,
            'report_created',
            'Signalement enregistré',
            $report->zone_assignment === 'non_affecte'
                ? ReportCatalog::UNASSIGNED_NOTICE
                : 'Votre signalement a été enregistré. Il s\'agit d\'une déclaration, pas d\'une panne confirmée.',
        );

        $payload = $this->presenter->present($user, $report, true);
        $payload['suggested_category'] = $suggested;

        return ApiResponse::success($payload, 201);
    }

    public function qualify(User $actor, UserReport $report, array $input): JsonResponse
    {
        if (! $this->access->canView($actor, $report)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }
        if (! $this->access->canQualify($actor, $report)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        try {
            $updated = DB::transaction(function () use ($actor, $report, $input) {
                $locked = UserReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
                $from = $locked->status;
                $to = $input['status'] ?? $from;

                if (isset($input['status']) && $input['status'] !== $from) {
                    $allowed = ReportCatalog::operatorTransitions()[$from] ?? [];
                    if (! in_array($to, $allowed, true)) {
                        throw new ReportTransitionException('transition_interdite');
                    }
                }

                if (isset($input['qualified_category'])) {
                    $locked->qualified_category = $input['qualified_category'];
                }
                if (isset($input['priority'])) {
                    $locked->priority = $input['priority'];
                }

                if ($to !== $from) {
                    $locked->status = $to;
                    $locked->subscriber_status_label = ReportCatalog::subscriberLabel($to);
                    if ($to === 'en_cours_analyse' && $locked->qualified_at === null) {
                        $locked->qualified_at = now();
                    }
                    if (in_array($to, ['resolu', 'rejete'], true)) {
                        $locked->resolved_at = now();
                    }
                    if ($to === 'cloture') {
                        $locked->closed_at = now();
                    }
                }

                $locked->save();

                if (isset($input['qualified_category']) || isset($input['priority'])) {
                    $this->events->record($locked, $actor, 'qualified', $from, $locked->status, [
                        'qualified_category' => $locked->qualified_category,
                        'priority' => $locked->priority,
                    ]);
                }

                if ($to !== $from) {
                    $this->events->record($locked, $actor, 'status_changed', $from, $to);
                }

                if (! empty($input['internal_comment'])) {
                    ReportComment::query()->create([
                        'user_report_id' => $locked->id,
                        'user_id' => $actor->id,
                        'body' => $input['internal_comment'],
                        'is_internal' => true,
                    ]);
                    $this->events->record($locked, $actor, 'comment_added', $locked->status, $locked->status, [
                        'is_internal' => true,
                    ]);
                }

                if (! empty($input['request_info'])) {
                    ReportComment::query()->create([
                        'user_report_id' => $locked->id,
                        'user_id' => $actor->id,
                        'body' => $input['request_info'],
                        'is_internal' => false,
                    ]);
                    $this->events->record($locked, $actor, 'info_requested', $locked->status, $locked->status);
                }

                return $locked->fresh();
            });
        } catch (ReportTransitionException) {
            return ApiResponse::error('validation_failed', 'Cette transition de statut n\'est pas autorisée.', 422);
        }

        if (($input['status'] ?? null) !== null) {
            $this->notifier->notify(
                $updated,
                'report_status_changed',
                'Mise à jour de votre signalement',
                'Le statut de votre signalement a évolué. Ce n\'est pas une confirmation de panne.',
            );
        }
        if (! empty($input['request_info'])) {
            $this->notifier->notify(
                $updated,
                'report_info_requested',
                'Information demandée',
                'L\'équipe support demande une précision sur votre signalement.',
            );
        }

        return ApiResponse::success($this->presenter->present($actor, $updated, true));
    }

    public function reopen(User $user, UserReport $report): JsonResponse
    {
        if ($report->user_id !== $user->id) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        try {
            $updated = DB::transaction(function () use ($user, $report) {
                $locked = UserReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'resolu') {
                    throw new ReportTransitionException('transition_interdite');
                }
                if ($locked->reopen_count >= 1) {
                    throw new ReportTransitionException('reouverture_deja_utilisee');
                }
                if ($locked->resolved_at === null || $locked->resolved_at->lt(now()->subDays(7))) {
                    throw new ReportTransitionException('reouverture_hors_delai');
                }

                $from = $locked->status;
                $locked->forceFill([
                    'status' => 'en_cours_analyse',
                    'subscriber_status_label' => ReportCatalog::subscriberLabel('en_cours_analyse'),
                    'reopen_count' => $locked->reopen_count + 1,
                    'resolved_at' => null,
                ])->save();

                $this->events->record($locked, $user, 'status_changed', $from, 'en_cours_analyse', [
                    'reopened' => true,
                ]);

                return $locked->fresh();
            });
        } catch (ReportTransitionException $exception) {
            return ApiResponse::error('validation_failed', 'La réouverture n\'est pas autorisée.', 422, [
                'reason' => [$exception->getMessage()],
            ]);
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                return ApiResponse::error('conflict', 'Un signalement ouvert existe déjà pour cette session.', 409);
            }
            throw $exception;
        }

        $this->notifier->notify(
            $updated,
            'report_status_changed',
            'Signalement rouvert',
            'Votre signalement a été rouvert pour une nouvelle analyse.',
        );

        return ApiResponse::success($this->presenter->present($user, $updated, true));
    }

    public function assignZone(User $actor, UserReport $report, string $zoneId): JsonResponse
    {
        if (! $this->access->canAssignZone($actor)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }
        if (! $this->access->canView($actor, $report)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }
        if (GeographicZone::query()->whereKey($zoneId)->doesntExist()) {
            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                'zone_id' => ['La zone demandée est inconnue.'],
            ]);
        }

        $updated = DB::transaction(function () use ($actor, $report, $zoneId) {
            $locked = UserReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'geographic_zone_id' => $zoneId,
                'zone_assignment' => 'affecte',
            ])->save();
            $this->events->record($locked, $actor, 'zone_assigned', $locked->status, $locked->status, [
                'zone_id' => $zoneId,
            ]);

            return $locked->fresh();
        });

        $this->notifier->notify(
            $updated,
            'report_zone_assigned',
            'Signalement rattaché à une zone',
            ReportCatalog::ASSIGNED_NOTICE,
        );

        return ApiResponse::success($this->presenter->present($actor, $updated, true));
    }

    public function addComment(User $user, UserReport $report, string $body, bool $internal): JsonResponse
    {
        if (! $this->access->canView($user, $report)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }
        if ($internal && ! $this->access->canWriteInternal($user, $report)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }
        if (! $internal && $report->user_id !== $user->id && ! $this->access->canQualify($user, $report)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        DB::transaction(function () use ($user, $report, $body, $internal) {
            $locked = UserReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            ReportComment::query()->create([
                'user_report_id' => $locked->id,
                'user_id' => $user->id,
                'body' => $body,
                'is_internal' => $internal,
            ]);
            $this->events->record($locked, $user, 'comment_added', $locked->status, $locked->status, [
                'is_internal' => $internal,
            ]);
        });

        if (! $internal && $report->user_id !== $user->id) {
            $this->notifier->notify(
                $report,
                'report_comment',
                'Nouveau commentaire',
                'Un commentaire a été ajouté à votre signalement.',
            );
        }

        return ApiResponse::success($this->presenter->present($user, $report->fresh(), true), 201);
    }

    public static bool $failNextPut = false;

    public function addAttachment(User $user, UserReport $report, UploadedFile $file): JsonResponse
    {
        if ($report->user_id !== $user->id) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        $inspection = $this->attachments->inspect($file);
        if (! $inspection['ok']) {
            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                'file' => [$inspection['message']],
            ]);
        }

        $contents = file_get_contents($file->getRealPath());
        if ($contents === false) {
            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                'file' => ['Le fichier n\'a pas pu être lu.'],
            ]);
        }

        $storedName = (string) Str::uuid();
        $path = 'reports/'.$report->id.'/'.$storedName;
        $written = false;

        try {
            if (self::$failNextPut) {
                self::$failNextPut = false;
                $written = false;
            } else {
                $written = Storage::disk('local')->put($path, $contents) === true;
            }

            if (! $written) {
                $this->deleteStoredFile($path);

                return ApiResponse::error('internal_error', 'La pièce jointe n\'a pas pu être enregistrée.', 500);
            }

            $attachment = DB::transaction(function () use ($user, $report, $file, $inspection, $storedName, $path) {
                $locked = UserReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
                if ($locked->attachments()->count() >= AttachmentGuard::MAX_FILES) {
                    throw new ReportTransitionException('trop_de_fichiers');
                }

                $attachment = ReportAttachment::query()->create([
                    'user_report_id' => $locked->id,
                    'user_id' => $user->id,
                    'disk' => 'local',
                    'path' => $path,
                    'stored_name' => $storedName,
                    'original_name' => 'piece-jointe.'.$inspection['extension'],
                    'mime_type' => $inspection['mime'],
                    'detected_mime' => $inspection['mime'],
                    'size_bytes' => $file->getSize(),
                    'sha256' => hash_file('sha256', $file->getRealPath()) ?: null,
                ]);
                $this->events->record($locked, $user, 'attachment_added', $locked->status, $locked->status, [
                    'attachment_id' => $attachment->id,
                ]);

                return $attachment;
            });
        } catch (ReportTransitionException) {
            $this->deleteStoredFile($path);

            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                'file' => ['Un signalement accepte au plus 3 fichiers.'],
            ]);
        } catch (\Throwable $exception) {
            $this->deleteStoredFile($path);

            throw $exception;
        }

        return ApiResponse::success([
            'id' => $attachment->id,
            'mime_type' => $attachment->detected_mime,
            'size_bytes' => $attachment->size_bytes,
        ], 201);
    }

    private function deleteStoredFile(string $path): void
    {
        if (Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23505'
            || str_contains($exception->getMessage(), 'user_reports_one_open_per_session');
    }
}
