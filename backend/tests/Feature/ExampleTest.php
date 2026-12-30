<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_health_endpoint_exists(): void
    {
        $this->getJson('/api/v1/health')->assertSuccessful();
    }
}
