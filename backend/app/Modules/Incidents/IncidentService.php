<?php

namespace App\Modules\Incidents;

use App\Models\Alert;
use App\Models\GeographicZone;
use App\Models\Incident;
use App\Models\IncidentComment;
use App\Models\IncidentEvent;
use App\Models\User;
use App\Models\UserReport;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\PermissionCatalog;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class IncidentService
{
    public function __construct(private readonly IncidentPresenter $presenter) {}

    public function transform(User $actor, Alert $alert, string $title, ?string $summary): JsonResponse
    {
        if (! Gate::forUser($actor)->allows('view', $alert)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }
        if (! $actor->hasPermission(PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        try {
            $incident = DB::transaction(function () use ($actor, $alert, $title, $summary) {
                DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['incident-alert|'.$alert->id]);
                $locked = Alert::query()->whereKey($alert->id)->lockForUpdate()->firstOrFail();

                if ($locked->status !== 'confirmee') {
                    throw new IncidentRuleException('not_confirmed');
                }

                $existing = Incident::query()->where('source_alert_id', $locked->id)->first();
                if ($existing !== null) {
                    throw new IncidentRuleException('already_transformed', $existing->id);
                }

                $incident = Incident::query()->create([
                    'geographic_zone_id' => $locked->geographic_zone_id,
                    'title' => $title,
                    'summary' => $summary,
                    'status' => 'ouvert',
                    'origin' => 'alert',
                    'source_alert_id' => $locked->id,
                    'is_published' => false,
                    'is_simulated' => (bool) $locked->is_simulated,
                    'created_by' => $actor->id,
                ]);
                $incident->alerts()->attach($locked->id);
                $this->record($incident, $actor, 'incident_created', [
                    'origin' => 'alert',
                    'status' => 'ouvert',
                ]);

                return $incident;
            });
        } catch (IncidentRuleException $exception) {
            return $this->ruleError($exception);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) !== '23505') {
                throw $exception;
            }
            $existing = Incident::query()->where('source_alert_id', $alert->id)->first();

            return ApiResponse::error('conflict', 'Cette alerte a déjà été transformée en incident.', 409, [
                'incident_id' => [$existing?->id],
            ]);
        }

        AuditLogger::record('incident.created', $actor, Incident::class, $incident->id, [
            'origin' => 'alert',
            'zone_id' => $incident->geographic_zone_id,
        ]);

        return ApiResponse::success($this->presenter->present($incident->fresh(['zone', 'comments', 'events', 'reports']), true), 201);
    }

    public function createManual(User $actor, string $zoneId, string $title, ?string $summary): JsonResponse
    {
        if (! $actor->hasPermission(PermissionCatalog::INCIDENTS_CREATE_MANUAL)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $actor->loadMissing('profile');
        $zone = GeographicZone::query()->find($zoneId);
        if ($zone === null || ! $this->canAccessZone($actor, $zone->id)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        $incident = DB::transaction(function () use ($actor, $zone, $title, $summary) {
            $incident = Incident::query()->create([
                'geographic_zone_id' => $zone->id,
                'title' => $title,
                'summary' => $summary,
                'status' => 'ouvert',
                'origin' => 'manual',
                'source_alert_id' => null,
                'is_published' => false,
                'is_simulated' => (bool) $zone->is_simulated,
                'created_by' => $actor->id,
            ]);
            $this->record($incident, $actor, 'incident_created', [
                'origin' => 'manual',
                'status' => 'ouvert',
            ]);

            return $incident;
        });

        AuditLogger::record('incident.created', $actor, Incident::class, $incident->id, [
            'origin' => 'manual',
            'zone_id' => $incident->geographic_zone_id,
        ]);

        return ApiResponse::success($this->presenter->present($incident->fresh(['zone', 'comments', 'events', 'reports']), true), 201);
    }

    public function assign(User $actor, Incident $incident, int $assigneeId): JsonResponse
    {
        return $this->mutate($actor, $incident, PermissionCatalog::INCIDENTS_ASSIGN, function (Incident $locked) use ($actor, $assigneeId) {
            $assignee = User::query()->with(['roles.permissions', 'profile'])->find($assigneeId);
            if ($assignee === null) {
                throw new IncidentRuleException('assignee_missing');
            }
            if (! $assignee->isActive()) {
                throw new IncidentRuleException('assignee_inactive');
            }
            if (! $assignee->hasPermission(PermissionCatalog::OPERATOR_ACCESS)) {
                throw new IncidentRuleException('assignee_not_operator');
            }
            if (! $this->canAccessZone($assignee, (string) $locked->geographic_zone_id)) {
                throw new IncidentRuleException('assignee_out_of_zone');
            }
            $locked->forceFill(['assigned_to' => $assignee->id])->save();
            $this->record($locked, $actor, 'incident_assigned', ['assigned_to' => $assignee->id]);
            AuditLogger::record('incident.assigned', $actor, Incident::class, $locked->id, [
                'assigned_to' => $assignee->id,
            ]);
        });
    }

    public function comment(User $actor, Incident $incident, string $body): JsonResponse
    {
        return $this->mutate($actor, $incident, PermissionCatalog::INCIDENTS_COMMENT, function (Incident $locked) use ($actor, $body) {
            IncidentComment::query()->create([
                'incident_id' => $locked->id,
                'user_id' => $actor->id,
                'body' => $body,
            ]);
            $this->record($locked, $actor, 'incident_commented', []);
            AuditLogger::record('incident.commented', $actor, Incident::class, $locked->id);
        });
    }

    public function transition(User $actor, Incident $incident, string $to, ?string $reason): JsonResponse
    {
        return $this->mutate($actor, $incident, PermissionCatalog::INCIDENTS_TRANSITION, function (Incident $locked) use ($actor, $to, $reason) {
            $from = $locked->status;
            if ($from === $to) {
                throw new IncidentRuleException('same_status');
            }
            if (! $this->transitionAllowed($from, $to)) {
                throw new IncidentRuleException('transition_forbidden');
            }
            if ($from === 'resolu' && $to === 'en_cours' && ($reason === null || trim($reason) === '')) {
                throw new IncidentRuleException('reason_required');
            }

            $locked->forceFill(['status' => $to])->save();
            $this->record($locked, $actor, $to === 'clos' ? 'incident_closed' : 'incident_transitioned', [
                'from_status' => $from,
                'to_status' => $to,
                'reason' => $reason,
            ]);
            AuditLogger::record('incident.transitioned', $actor, Incident::class, $locked->id, [
                'from_status' => $from,
                'to_status' => $to,
            ]);

            if ($to === 'clos' && $locked->is_published) {
                $locked->forceFill([
                    'is_published' => false,
                    'published_at' => null,
                ])->save();
                $this->record($locked, $actor, 'incident_unpublished', [
                    'reason' => 'cloture',
                ]);
                AuditLogger::record('incident.unpublished', $actor, Incident::class, $locked->id, [
                    'reason' => 'cloture',
                ]);
            }
        });
    }

    public function publish(User $actor, Incident $incident): JsonResponse
    {
        return $this->mutate($actor, $incident, PermissionCatalog::INCIDENTS_PUBLISH, function (Incident $locked) use ($actor) {
            if ($locked->status === 'clos') {
                throw new IncidentRuleException('closed');
            }
            $zone = GeographicZone::query()->find($locked->geographic_zone_id);
            if ($locked->is_simulated && ($zone === null || ! $zone->is_simulated)) {
                throw new IncidentRuleException('simulated_real_zone');
            }
            if ($locked->is_published) {
                return;
            }
            $locked->forceFill([
                'is_published' => true,
                'published_at' => now(),
            ])->save();
            $this->record($locked, $actor, 'incident_published', []);
            AuditLogger::record('incident.published', $actor, Incident::class, $locked->id);
        });
    }

    public function unpublish(User $actor, Incident $incident): JsonResponse
    {
        return $this->mutate($actor, $incident, PermissionCatalog::INCIDENTS_PUBLISH, function (Incident $locked) use ($actor) {
            if (! $locked->is_published) {
                return;
            }
            $locked->forceFill([
                'is_published' => false,
                'published_at' => null,
            ])->save();
            $this->record($locked, $actor, 'incident_unpublished', []);
            AuditLogger::record('incident.unpublished', $actor, Incident::class, $locked->id);
        });
    }

    public function linkReport(User $actor, Incident $incident, string $reportId): JsonResponse
    {
        return $this->mutate($actor, $incident, PermissionCatalog::INCIDENTS_LINK_REPORT, function (Incident $locked) use ($actor, $reportId) {
            $report = UserReport::query()->find($reportId);
            if ($report === null || $report->geographic_zone_id !== $locked->geographic_zone_id) {
                throw new IncidentRuleException('report_missing');
            }
            $already = DB::table('incident_reports')->where('user_report_id', $report->id)->first();
            if ($already !== null) {
                throw new IncidentRuleException('report_linked', $already->incident_id);
            }
            $locked->reports()->attach($report->id);
            $this->record($locked, $actor, 'incident_report_linked', [
                'report_id' => $report->id,
            ]);
            AuditLogger::record('incident.report_linked', $actor, Incident::class, $locked->id, [
                'report_id' => $report->id,
            ]);
        });
    }

    /**
     * @param  callable(Incident): void  $callback
     */
    private function mutate(User $actor, Incident $incident, string $permission, callable $callback): JsonResponse
    {
        if (! Gate::forUser($actor)->allows('view', $incident)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }
        if (! $actor->hasPermission($permission)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        try {
            DB::transaction(function () use ($incident, $callback) {
                $locked = Incident::query()->whereKey($incident->id)->lockForUpdate()->firstOrFail();
                $callback($locked);
            });
        } catch (IncidentRuleException $exception) {
            return $this->ruleError($exception);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) !== '23505') {
                throw $exception;
            }

            return ApiResponse::error('conflict', 'Ce signalement est déjà rattaché à un incident.', 409);
        }

        return ApiResponse::success($this->presenter->present($incident->fresh(['zone', 'comments', 'events', 'reports']), true));
    }

    private function transitionAllowed(string $from, string $to): bool
    {
        return match ($from) {
            'ouvert' => $to === 'en_cours',
            'en_cours' => $to === 'resolu',
            'resolu' => in_array($to, ['clos', 'en_cours'], true),
            default => false,
        };
    }

    private function canAccessZone(User $actor, string $zoneId): bool
    {
        if ($actor->hasPermission(PermissionCatalog::INCIDENTS_READ_ALL)) {
            return true;
        }

        return $actor->profile?->geographic_zone_id === $zoneId;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function record(Incident $incident, User $actor, string $type, array $payload): void
    {
        IncidentEvent::query()->create([
            'incident_id' => $incident->id,
            'user_id' => $actor->id,
            'event_type' => $type,
            'payload' => $payload === [] ? null : $payload,
        ]);
    }

    private function ruleError(IncidentRuleException $exception): JsonResponse
    {
        return match ($exception->reason) {
            'not_confirmed' => ApiResponse::error('validation_failed', 'Seule une alerte confirmée peut devenir un incident.', 422),
            'already_transformed' => ApiResponse::error('conflict', 'Cette alerte a déjà été transformée en incident.', 409, [
                'incident_id' => [$exception->incidentId],
            ]),
            'same_status' => ApiResponse::error('conflict', 'Cet incident a déjà ce statut.', 409),
            'transition_forbidden' => ApiResponse::error('validation_failed', 'Cette transition de statut est interdite.', 422),
            'reason_required' => ApiResponse::error('validation_failed', 'Le motif de réouverture est obligatoire.', 422),
            'closed' => ApiResponse::error('validation_failed', 'Un incident clos ne peut pas être publié.', 422),
            'simulated_real_zone' => ApiResponse::error('validation_failed', 'Un incident simulé ne peut être publié que dans une zone de démonstration.', 422),
            'report_missing' => ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404),
            'report_linked' => ApiResponse::error('conflict', 'Ce signalement est déjà rattaché à un incident.', 409, [
                'incident_id' => [$exception->incidentId],
            ]),
            'assignee_missing' => ApiResponse::error('assignee_missing', 'Le destinataire est introuvable.', 422),
            'assignee_inactive' => ApiResponse::error('assignee_inactive', 'Le destinataire n\'est pas un compte actif.', 422),
            'assignee_not_operator' => ApiResponse::error('assignee_not_operator', 'Le destinataire doit être un opérateur.', 422),
            'assignee_out_of_zone' => ApiResponse::error('assignee_out_of_zone', 'Le destinataire n\'a pas accès à la zone de cet incident.', 422),
            default => ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422),
        };
    }
}
