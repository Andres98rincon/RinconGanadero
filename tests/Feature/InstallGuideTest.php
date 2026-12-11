<?php

namespace Tests\Feature;

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstallGuideTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_guide_shows_the_animated_steps_for_each_device(): void
    {
        $this->get(route('install.guide'))
            ->assertOk()
            ->assertSee('Lleva '.config('app.name').' en tu pantalla principal')
            ->assertSeeInOrder(['Android', 'iPhone', 'Computador'])
            ->assertSee('Añadir a pantalla de inicio')
            ->assertSee('data-pwa-install', false);
    }

    public function test_install_button_falls_back_to_the_guide(): void
    {
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('<meta name="install-guide-url" content="'.route('install.guide').'">', false);
    }
}
