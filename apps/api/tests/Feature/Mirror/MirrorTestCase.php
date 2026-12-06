<?php
namespace Tests\Feature\Mirror;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
abstract class MirrorTestCase extends TestCase
{
    use RefreshDatabase;
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        // Force an isolated in-memory database BEFORE RefreshDatabase runs.
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('mail.default', 'array');
        return $app;
    }
}
