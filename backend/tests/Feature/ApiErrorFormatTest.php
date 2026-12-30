<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiErrorFormatTest extends TestCase
{
    public function test_unknown_api_route_returns_standard_not_found_payload(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found')
            ->assertJsonPath('error.message', 'Cette ressource est introuvable.')
            ->assertJsonStructure([
                'error' => ['code', 'message', 'request_id'],
            ]);
    }

    public function test_root_is_not_a_public_application_page(): void
    {
        $this->getJson('/')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');
    }
}
