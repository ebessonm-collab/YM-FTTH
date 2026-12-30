<?php

namespace Tests\Feature;

use App\Models\GeographicZone;
use App\Models\Incident;
use App\Models\ReportAttachment;
use App\Models\ReportComment;
use App\Models\User;
use App\Models\UserReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthorizationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_business_routes_reject_anonymous_calls(): void
    {
        $this->getJson('/api/v1/profile')->assertUnauthorized();
        $this->getJson('/api/v1/admin/users')->assertUnauthorized();
        $this->getJson('/api/v1/reports')->assertUnauthorized();
    }

    public function test_roles_limit_admin_and_operator_access(): void
    {
        $subscriber = User::factory()->withRole('subscriber')->create();
        $support = User::factory()->withRole('support_agent')->create();
        $analyst = User::factory()->withRole('analyst')->create();
        $admin = User::factory()->withRole('administrator')->create();

        Sanctum::actingAs($subscriber);
        $this->getJson('/api/v1/admin/users')->assertForbidden();

        Sanctum::actingAs($support);
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $this->getJson('/api/v1/reports')->assertOk();

        Sanctum::actingAs($analyst);
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $this->getJson('/api/v1/admin/roles')->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/users')->assertOk();
        $this->getJson('/api/v1/admin/roles')->assertOk();
        $this->getJson('/api/v1/admin/audit-logs')->assertOk();
    }

    public function test_subscriber_cannot_read_another_subscribers_report_comments_or_attachments(): void
    {
        $owner = User::factory()->withRole('subscriber')->create();
        $other = User::factory()->withRole('subscriber')->create();

        $report = UserReport::query()->create([
            'user_id' => $owner->id,
            'category' => 'lenteur',
            'description' => 'Signalement fictif de test',
            'status' => 'nouveau',
            'is_simulated' => true,
        ]);

        ReportComment::query()->create([
            'user_report_id' => $report->id,
            'user_id' => $owner->id,
            'body' => 'Commentaire visible par le titulaire',
            'is_internal' => false,
        ]);
        ReportComment::query()->create([
            'user_report_id' => $report->id,
            'user_id' => $owner->id,
            'body' => 'Note interne support',
            'is_internal' => true,
        ]);
        $attachment = ReportAttachment::query()->create([
            'user_report_id' => $report->id,
            'user_id' => $owner->id,
            'disk' => 'local',
            'path' => 'reports/demo.txt',
            'original_name' => 'demo.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => 12,
        ]);

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/reports/'.$report->id)
            ->assertOk()
            ->assertJsonPath('data.comments.0.body', 'Commentaire visible par le titulaire')
            ->assertJsonMissing(['body' => 'Note interne support']);

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/reports/'.$report->id)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');
        $this->getJson('/api/v1/reports/'.$report->id.'/attachments/'.$attachment->id)
            ->assertNotFound();
        $this->getJson('/api/v1/reports')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_published_incidents_are_limited_to_the_subscriber_zone(): void
    {
        $north = GeographicZone::query()->create([
            'code' => 'ZONE-TEST-NORD',
            'name' => 'Zone test nord fictive',
            'is_simulated' => true,
        ]);
        $south = GeographicZone::query()->create([
            'code' => 'ZONE-TEST-SUD',
            'name' => 'Zone test sud fictive',
            'is_simulated' => true,
        ]);
        DB::update('UPDATE geographic_zones SET geom = ST_Multi(ST_GeomFromText(?, 4326)) WHERE id IN (?, ?)', [
            'POLYGON((0 0, 0 1, 1 1, 1 0, 0 0))',
            $north->id,
            $south->id,
        ]);

        $subscriber = User::factory()->withRole('subscriber')->create();
        $subscriber->profile()->update(['geographic_zone_id' => $north->id]);

        Incident::query()->create([
            'geographic_zone_id' => $north->id,
            'title' => 'Incident publié zone nord fictive',
            'status' => 'ouvert',
            'origin' => 'manual',
            'is_published' => true,
            'published_at' => now(),
            'is_simulated' => true,
        ]);
        Incident::query()->create([
            'geographic_zone_id' => $south->id,
            'title' => 'Incident publié zone sud fictive',
            'status' => 'ouvert',
            'origin' => 'manual',
            'is_published' => true,
            'published_at' => now(),
            'is_simulated' => true,
        ]);
        Incident::query()->create([
            'geographic_zone_id' => $north->id,
            'title' => 'Incident non publié',
            'status' => 'ouvert',
            'origin' => 'manual',
            'is_published' => false,
            'is_simulated' => true,
        ]);

        Sanctum::actingAs($subscriber->fresh(['roles.permissions', 'profile']));

        $this->getJson('/api/v1/zones/'.$north->id.'/published-incidents')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Incident publié zone nord fictive')
            ->assertJsonPath('data.0.is_simulated', true);

        $this->getJson('/api/v1/zones/'.$south->id.'/published-incidents')
            ->assertNotFound();
    }

    public function test_profile_update_keeps_subscription_information_declarative(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/profile', [
            'declared_offer_label' => 'Offre déclarée fictive',
            'declared_subscriber_ref' => 'REF-DEMO',
        ])->assertOk()
            ->assertJsonPath('data.profile.subscription_info_verified', false)
            ->assertJsonPath('data.profile.declared_offer_label', 'Offre déclarée fictive');
    }
}
