<?php

namespace Tests;

use App\Models\Tenant;
use App\Support\TenantUrl;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function assertTenantHandoff(TestResponse $response, Tenant $tenant, string $targetUrl): void
    {
        $location = (string) $response->headers->get('Location');

        $this->assertStringStartsWith(TenantUrl::for($tenant), $location);
        $this->assertStringContainsString('/auth/handoff/', $location);

        $this->get($location)->assertRedirect($targetUrl);
    }
}
