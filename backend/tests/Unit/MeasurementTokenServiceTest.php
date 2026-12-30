<?php

namespace Tests\Unit;

use App\Models\TestSession;
use App\Services\MeasurementTokenService;
use RuntimeException;
use Tests\TestCase;

class MeasurementTokenServiceTest extends TestCase
{
    public function test_issue_and_parse_round_trip(): void
    {
        $session = new TestSession;
        $session->id = '3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210';
        $session->user_id = 7;
        $session->test_server_id = 'b2e0c1a4-1111-4222-8333-444455556666';

        $service = new MeasurementTokenService;
        $issued = $service->issue($session);
        $claims = $service->parse($issued['token']);

        $this->assertSame($session->id, $claims['sid']);
        $this->assertSame(7, $claims['uid']);
        $this->assertContains('download', $claims['scp']);
        $this->assertSame($issued['hash'], $service->hash($issued['token']));
        $this->assertStringStartsWith('mct1.', $issued['token']);
    }

    public function test_parse_rejects_tampered_token(): void
    {
        $session = new TestSession;
        $session->id = '3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210';
        $session->user_id = 7;
        $session->test_server_id = 'b2e0c1a4-1111-4222-8333-444455556666';

        $service = new MeasurementTokenService;
        $issued = $service->issue($session);
        $tampered = substr($issued['token'], 0, -2).'aa';

        $this->expectException(RuntimeException::class);
        $service->parse($tampered);
    }
}
