<?php
namespace Tests\Feature;
use Tests\TestCase;
final class HealthTest extends TestCase
{
    public function test_health_endpoint_returns_the_expected_service(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertExactJson([
            'service' => 'ai-mirror-api', 'status' => 'ok', 'version' => '0.1.0',
        ]);
    }
}
