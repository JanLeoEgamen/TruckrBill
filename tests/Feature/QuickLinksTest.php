<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuickLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_box_is_drawn_only_with_its_permission(): void
    {
        $this->actingAs($this->userWith('view quick-links'))->get(route('profile.edit'))
            ->assertOk()->assertSee('data-quick-links', false);

        $this->actingAs($this->userWith('view users'))->get(route('profile.edit'))
            ->assertOk()->assertDontSee('data-quick-links', false);
    }

    public function test_the_phone_top_bar_holds_the_search_icon_and_the_page_has_no_search_row(): void
    {
        $html = $this->actingAs($this->userWith('view quick-links'))->get(route('profile.edit'))
            ->assertOk()->assertSee('data-quick-links-open', false)->getContent();

        // One icon button in the bar; the box itself is drawn inside the layer, not on its own row.
        $this->assertSame(1, substr_count($html, 'data-quick-links-open'));
        $this->assertStringContainsString('id="phone-quick-links-bar"', $html);

        $this->actingAs($this->userWith('view users'))->get(route('profile.edit'))
            ->assertOk()->assertDontSee('data-quick-links-open', false);
    }

    public function test_a_super_admin_has_it_and_a_customer_does_not(): void
    {
        $this->actingAs($this->superAdmin())->get(route('profile.edit'))->assertSee('data-quick-links', false);

        $customer = User::factory()->create();
        $customer->assignRole(Role::CUSTOMER);

        $this->actingAs($customer)->get(route('profile.edit'))->assertOk()->assertDontSee('data-quick-links', false);
    }
}
