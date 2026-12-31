<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\GeographicZone;
use App\Models\Incident;
use App\Models\IncidentEvent;
use App\Models\User;
use App\Models\UserReport;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IncidentApiTest extends TestCase
{
    use RefreshDatabase;

    private GeographicZone $zone;

    private GeographicZone $otherZone;

    private GeographicZone $realZone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->zone = $this->makeZone('ZONE-INC-NORD', true);
        $this->otherZone = $this->makeZone('ZONE-INC-SUD', true);
        $this->realZone = $this->makeZone('ZONE-INC-REELLE', false);
    }

    public function test_permissions_match_validated_incident_roles(): void
    {
        $analyst = $this->operator('analyst', $this->zone);
        $support = $this->operator('support_agent', $this->zone);
        $supervisor = $this->operator('supervisor', $this->zone);
        $admin = $this->operator('administrator', $this->zone);

        $this->assertFalse($analyst->hasPermission(PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT));
        $this->assertFalse($support->hasPermission(PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT));
        $this->assertTrue($supervisor->hasPermission(PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT));
        $this->assertTrue($admin->hasPermission(PermissionCatalog::INCIDENTS_READ_ALL));
        $this->assertFalse($supervisor->hasPermission(PermissionCatalog::INCIDENTS_READ_ALL));
        $this->assertTrue($analyst->hasPermission(PermissionCatalog::INCIDENTS_COMMENT));
        $this->assertFalse($analyst->hasPermission(PermissionCatalog::INCIDENTS_TRANSITION));
        $this->assertFalse($analyst->hasPermission(PermissionCatalog::INCIDENTS_PUBLISH));
    }

    public function test_supervisor_transforms_confirmed_alert_and_analyst_cannot(): void
    {
        $alert = $this->alert('confirmee', true);
        Sanctum::actingAs($this->operator('analyst', $this->zone));
        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/to-incident', [
            'title' => 'Tentative analyste',
        ])->assertForbidden();

        Sanctum::actingAs($this->operator('support_agent', $this->zone));
        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/to-incident', [
            'title' => 'Tentative support',
        ])->assertForbidden();

        Sanctum::actingAs($this->operator('supervisor', $this->zone));
        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/to-incident', [
            'title' => 'Incident de zone fictive',
        ])->assertCreated()
            ->assertJsonPath('data.origin', 'alert')
            ->assertJsonPath('data.status', 'ouvert')
            ->assertJsonPath('data.is_simulated', true)
            ->assertJsonPath('data.simulation_label', 'Simulation — données fictives')
            ->assertJsonPath('data.is_published', false);

        $this->assertSame('confirmee', $alert->fresh()->status);
        $this->assertSame(1, Incident::query()->count());
    }

    public function test_unconfirmed_alert_cannot_become_an_incident(): void
    {
        $alert = $this->alert('a_qualifier', false);
        Sanctum::actingAs($this->operator('supervisor', $this->zone));

        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/to-incident', [
            'title' => 'Trop tôt',
        ])->assertStatus(422);

        $this->assertSame(0, Incident::query()->count());
    }

    public function test_second_transformation_returns_conflict_with_existing_incident(): void
    {
        $alert = $this->alert('confirmee', false);
        Sanctum::actingAs($this->operator('supervisor', $this->zone));
        $first = $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/to-incident', [
            'title' => 'Premier incident',
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/to-incident', [
            'title' => 'Second incident',
        ])->assertStatus(409)->assertJsonPath('error.details.incident_id.0', $first);

        $this->assertSame(1, Incident::query()->count());
    }

    public function test_zone_isolation_hides_foreign_incident(): void
    {
        $incident = $this->manualIncident($this->zone, true);
        Sanctum::actingAs($this->operator('supervisor', $this->otherZone));

        $this->getJson('/api/v1/operator/incidents/'.$incident->id)->assertNotFound();
        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/transition', [
            'status' => 'en_cours',
        ])->assertNotFound();
    }

    public function test_allowed_and_forbidden_transitions_and_close_unpublishes(): void
    {
        $incident = $this->manualIncident($this->zone, true);
        Sanctum::actingAs($this->operator('supervisor', $this->zone));

        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/transition', [
            'status' => 'resolu',
        ])->assertStatus(422);

        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/transition', ['status' => 'en_cours'])->assertOk();
        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/transition', ['status' => 'resolu'])->assertOk();
        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/publish')->assertOk()
            ->assertJsonPath('data.is_published', true);

        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/transition', [
            'status' => 'en_cours',
        ])->assertStatus(422);

        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/transition', [
            'status' => 'en_cours',
            'reason' => 'Reprise après vérification.',
        ])->assertOk()->assertJsonPath('data.status', 'en_cours');

        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/transition', ['status' => 'resolu'])->assertOk();
        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/transition', ['status' => 'clos'])
            ->assertOk()
            ->assertJsonPath('data.status', 'clos')
            ->assertJsonPath('data.is_published', false);

        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/transition', [
            'status' => 'en_cours',
            'reason' => 'Trop tard.',
        ])->assertStatus(422);

        $this->assertTrue(IncidentEvent::query()->where('event_type', 'incident_unpublished')->exists());
    }

    public function test_analyst_can_comment_but_cannot_transition_or_publish(): void
    {
        $incident = $this->manualIncident($this->zone, true);
        Sanctum::actingAs($this->operator('analyst', $this->zone));

        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/comments', [
            'body' => 'Lecture et commentaire seulement.',
        ])->assertOk();
        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/transition', [
            'status' => 'en_cours',
        ])->assertForbidden();
        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/publish')->assertForbidden();
    }

    public function test_simulated_incident_cannot_be_published_in_a_real_zone(): void
    {
        $incident = Incident::query()->create([
            'geographic_zone_id' => $this->realZone->id,
            'title' => 'Incident fictif en zone réelle',
            'status' => 'ouvert',
            'origin' => 'manual',
            'is_published' => false,
            'is_simulated' => true,
        ]);
        Sanctum::actingAs($this->operator('administrator', $this->realZone));

        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/publish')->assertStatus(422);
        $this->assertFalse($incident->fresh()->is_published);

        $incident->forceFill([
            'is_published' => true,
            'published_at' => now(),
        ])->save();

        $subscriber = User::factory()->withRole('subscriber')->create();
        $subscriber->profile()->update(['geographic_zone_id' => $this->realZone->id]);
        Sanctum::actingAs($subscriber->fresh(['roles.permissions', 'profile']));

        $this->getJson('/api/v1/zones/'.$this->realZone->id.'/published-incidents')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_subscriber_reads_published_simulated_incident_only_in_demo_zone(): void
    {
        $incident = $this->manualIncident($this->zone, true);
        Sanctum::actingAs($this->operator('supervisor', $this->zone));
        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/publish')->assertOk();

        $subscriber = User::factory()->withRole('subscriber')->create();
        $subscriber->profile()->update(['geographic_zone_id' => $this->zone->id]);
        Sanctum::actingAs($subscriber->fresh(['roles.permissions', 'profile']));

        $response = $this->getJson('/api/v1/zones/'.$this->zone->id.'/published-incidents')->assertOk();
        $response->assertJsonPath('data.0.simulation_label', 'Simulation — données fictives');
        $response->assertJsonMissingPath('data.0.summary');
        $this->assertStringNotContainsString('report', $response->getContent());
    }

    public function test_manual_incident_on_simulated_zone_cannot_be_declared_real(): void
    {
        Sanctum::actingAs($this->operator('supervisor', $this->zone));
        $this->postJson('/api/v1/operator/incidents', [
            'geographic_zone_id' => $this->zone->id,
            'title' => 'Incident manuel fictif',
            'is_simulated' => false,
        ])->assertStatus(422);

        $this->postJson('/api/v1/operator/incidents', [
            'geographic_zone_id' => $this->zone->id,
            'title' => 'Incident manuel fictif',
        ])->assertCreated()->assertJsonPath('data.is_simulated', true);
    }

    public function test_report_link_requires_same_zone_and_stays_unique_without_identity(): void
    {
        $incident = $this->manualIncident($this->zone, true);
        $other = $this->manualIncident($this->otherZone, true);
        $report = $this->report($this->zone);
        $foreign = $this->report($this->otherZone);
        Sanctum::actingAs($this->operator('supervisor', $this->zone));

        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/reports', [
            'user_report_id' => $foreign->id,
        ])->assertNotFound();

        $linked = $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/reports', [
            'user_report_id' => $report->id,
        ])->assertOk();
        $this->assertSame([$report->id], $linked->json('data.report_ids'));
        $this->assertStringNotContainsString($report->user->email, $linked->getContent());

        Sanctum::actingAs($this->operator('supervisor', $this->otherZone));
        $this->postJson('/api/v1/operator/incidents/'.$other->id.'/reports', [
            'user_report_id' => $report->id,
        ])->assertNotFound();

        Sanctum::actingAs($this->operator('supervisor', $this->zone));
        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/reports', [
            'user_report_id' => $report->id,
        ])->assertStatus(409);

        $this->assertSame(1, DB::table('incident_reports')->count());
    }

    public function test_supervisor_assigns_an_incident_to_a_zone_operator(): void
    {
        $incident = $this->manualIncident($this->zone, true);
        $assignee = $this->operator('analyst', $this->zone);
        Sanctum::actingAs($this->operator('supervisor', $this->zone));

        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/assign', [
            'assigned_to' => $assignee->id,
        ])->assertOk()->assertJsonPath('data.assigned_to', $assignee->id);

        $this->assertSame($assignee->id, $incident->fresh()->assigned_to);
        $this->assertTrue(IncidentEvent::query()->where('event_type', 'incident_assigned')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'incident.assigned')->exists());
    }

    public function test_assignment_refuses_subscriber_foreign_operator_inactive_and_missing_user(): void
    {
        $incident = $this->manualIncident($this->zone, true);
        $subscriber = User::factory()->withRole('subscriber')->create();
        $subscriber->profile()->update(['geographic_zone_id' => $this->zone->id]);
        $foreign = $this->operator('analyst', $this->otherZone);
        $inactive = $this->operator('support_agent', $this->zone);
        $inactive->forceFill(['status' => 'inactive'])->save();
        Sanctum::actingAs($this->operator('supervisor', $this->zone));

        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/assign', [
            'assigned_to' => $subscriber->id,
        ])->assertStatus(422)->assertJsonPath('error.code', 'assignee_not_operator');

        $foreignResponse = $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/assign', [
            'assigned_to' => $foreign->id,
        ])->assertStatus(422)->assertJsonPath('error.code', 'assignee_out_of_zone');
        $this->assertStringNotContainsString($foreign->email, $foreignResponse->getContent());

        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/assign', [
            'assigned_to' => $inactive->id,
        ])->assertStatus(422)->assertJsonPath('error.code', 'assignee_inactive');

        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/assign', [
            'assigned_to' => 999999,
        ])->assertStatus(422)->assertJsonPath('error.code', 'assignee_missing');

        $this->assertNull($incident->fresh()->assigned_to);
    }

    public function test_analyst_and_support_cannot_assign_an_incident(): void
    {
        $incident = $this->manualIncident($this->zone, true);
        $assignee = $this->operator('supervisor', $this->zone);

        Sanctum::actingAs($this->operator('analyst', $this->zone));
        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/assign', [
            'assigned_to' => $assignee->id,
        ])->assertForbidden();

        Sanctum::actingAs($this->operator('support_agent', $this->zone));
        $this->postJson('/api/v1/operator/incidents/'.$incident->id.'/assign', [
            'assigned_to' => $assignee->id,
        ])->assertForbidden();

        $this->assertNull($incident->fresh()->assigned_to);
    }

    public function test_incident_events_are_append_only(): void
    {
        $this->manualIncident($this->zone, true);
        $event = IncidentEvent::query()->firstOrFail();
        $this->expectException(\RuntimeException::class);
        $event->forceFill(['event_type' => 'altered'])->save();
    }

    public function test_incident_events_reject_direct_sql_update(): void
    {
        $this->manualIncident($this->zone, true);
        $event = IncidentEvent::query()->firstOrFail();

        try {
            DB::transaction(function () use ($event): void {
                DB::update('UPDATE incident_events SET event_type = ? WHERE id = ?', ['changed', $event->id]);
            });
            $this->fail('UPDATE SQL aurait dû être rejeté');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        $this->assertSame('incident_created', $event->fresh()->event_type);
    }

    public function test_incident_events_reject_direct_sql_delete(): void
    {
        $this->manualIncident($this->zone, true);
        $event = IncidentEvent::query()->firstOrFail();

        try {
            DB::transaction(function () use ($event): void {
                DB::delete('DELETE FROM incident_events WHERE id = ?', [$event->id]);
            });
            $this->fail('DELETE SQL aurait dû être rejeté');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        $this->assertTrue(IncidentEvent::query()->whereKey($event->id)->exists());
    }

    public function test_correlation_command_does_not_create_an_incident(): void
    {
        Artisan::call('correlation:evaluate', [
            '--zone' => $this->zone->id,
            '--force' => true,
        ]);

        $this->assertSame(0, Incident::query()->count());
        $this->assertSame(0, DB::table('incident_reports')->count());
    }

    private function makeZone(string $code, bool $simulated): GeographicZone
    {
        return GeographicZone::query()->create([
            'code' => $code,
            'name' => $code,
            'is_simulated' => $simulated,
        ]);
    }

    private function operator(string $role, GeographicZone $zone): User
    {
        $user = User::factory()->withRole($role)->create();
        $user->profile()->update(['geographic_zone_id' => $zone->id]);

        return $user->fresh(['roles.permissions', 'profile']);
    }

    private function alert(string $status, bool $simulated): Alert
    {
        return Alert::query()->create([
            'geographic_zone_id' => $this->zone->id,
            'alert_type' => 'degradation_collective',
            'rule_code' => 'acces_collectif',
            'status' => $status,
            'episode_state' => 'active',
            'observation_state' => 'nouvelle',
            'is_simulated' => $simulated,
            'simulation_label' => $simulated ? 'Simulation — données fictives' : null,
        ]);
    }

    private function manualIncident(GeographicZone $zone, bool $simulated): Incident
    {
        $incident = Incident::query()->create([
            'geographic_zone_id' => $zone->id,
            'title' => 'Incident manuel de test',
            'status' => 'ouvert',
            'origin' => 'manual',
            'is_published' => false,
            'is_simulated' => $simulated,
        ]);
        IncidentEvent::query()->create([
            'incident_id' => $incident->id,
            'event_type' => 'incident_created',
            'payload' => ['origin' => 'manual'],
        ]);

        return $incident;
    }

    private function report(GeographicZone $zone): UserReport
    {
        $user = User::factory()->withRole('subscriber')->create();
        $user->profile()->update(['geographic_zone_id' => $zone->id]);

        return UserReport::query()->create([
            'user_id' => $user->id,
            'geographic_zone_id' => $zone->id,
            'category' => 'latence',
            'description' => 'Signalement fictif de test incident.',
            'status' => 'en_cours_analyse',
            'zone_assignment' => 'affecte',
            'is_simulated' => true,
        ])->fresh(['user']);
    }
}
