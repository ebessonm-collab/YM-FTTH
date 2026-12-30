<?php

namespace Tests\Unit;

use App\Support\HealthChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthCheckerTest extends TestCase
{
    use RefreshDatabase;

    public function test_checker_reports_ok_when_postgis_answers(): void
    {
        $payload = app(HealthChecker::class)->check();

        $this->assertSame('ok', $payload['status']);
        $this->assertSame('ok', $payload['database']);
        $this->assertSame('ok', $payload['postgis']);
        $this->assertSame('moov-connect-ai-api', $payload['service']);
    }
}
