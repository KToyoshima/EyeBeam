<?php

namespace EyeBeam\Tests;

use Illuminate\Contracts\Console\Kernel;

class AllowedEnvironmentTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('eyebeam.allowed_environments', ['local']);
    }

    public function test_the_scan_command_is_missing_in_other_environments(): void
    {
        $this->assertArrayNotHasKey('eyebeam:scan', $this->app->make(Kernel::class)->all());
    }

    public function test_the_page_is_missing_in_other_environments(): void
    {
        $this->get('/eyebeam')->assertNotFound();
        $this->get('/eyebeam/scan')->assertNotFound();
    }
}
