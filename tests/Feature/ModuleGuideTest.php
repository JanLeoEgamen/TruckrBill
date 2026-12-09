<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ModuleGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_guide_names_a_route_and_has_well_formed_steps(): void
    {
        // Labels that equal a language file name would translate to an array (see CLAUDE.md).
        foreach (config('guides') as $route => $guide) {
            $this->assertTrue(Route::has($route), $route);

            foreach ($guide['steps'] as $step) {
                [, , , $scene] = $step;
                [$type, , , $rows] = $scene;

                $this->assertContains($type, ['card', 'form', 'list', 'dish', 'tabs'], $route);
                $this->assertCount(5, $scene, $route);

                if ($type !== 'dish') {
                    foreach ($rows as $row) {
                        $this->assertCount(2, explode('|', $row), $route . ': ' . $row);
                    }
                }
            }
        }
    }

    // Draws every page that takes no record, so a broken scene cannot hide.
    public function test_every_page_with_a_guide_draws_it(): void
    {
        $admin = $this->superAdmin();

        foreach (array_keys(config('guides')) as $route) {
            if (str_ends_with($route, '.show')) {
                continue;
            }

            $this->actingAs($admin)->get(route($route))->assertOk()->assertSee('data-module-guide', false)->assertSee('data-guide-open', false);
        }
    }

    public function test_a_step_that_needs_a_permission_is_left_out_without_it(): void
    {
        $this->actingAs($this->userWith('view users'))
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Find someone')
            ->assertDontSee('Invite by email');

        $this->actingAs($this->userWith('view users', 'create users'))
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Invite by email');
    }
}
