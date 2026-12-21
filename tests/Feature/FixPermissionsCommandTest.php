<?php

namespace Tests\Feature;

use Illuminate\Support\ServiceProvider;
use Tests\TestCase;

/**
 * Schreibrechte nach Updates (wolfcash-deploy → artisan optimize).
 */
class FixPermissionsCommandTest extends TestCase
{
    public function test_command_runs_without_error(): void
    {
        $this->artisan('wolfcash:fix-permissions')->assertSuccessful();
    }

    public function test_runs_as_part_of_optimize(): void
    {
        $this->assertContains('wolfcash:fix-permissions', ServiceProvider::$optimizeCommands);
    }
}
