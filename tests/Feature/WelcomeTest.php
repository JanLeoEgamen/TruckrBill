<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// The public landing page and the signed-out pages share one look (layouts/guest, components/public-nav).
class WelcomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visitor_sees_the_app_name_and_the_way_in(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Truckerbill</title>', false)
            ->assertSee(route('login'), false)
            ->assertSee(route('register'), false)
            ->assertSee('Create an account')
            // Nothing private: no way to the app's pages for a visitor.
            ->assertDontSee('Open dashboard');
    }

    public function test_the_landing_page_uses_the_saved_name(): void
    {
        Setting::setAppName('Haul Desk');

        $this->get('/')->assertOk()->assertSee('<title>Haul Desk</title>', false)->assertDontSee('Truckerbill');
    }

    public function test_the_landing_page_reads_nothing_from_the_database_of_its_own(): void
    {
        // The name comes from the one cached settings read; the page itself runs no other query.
        $this->get('/')->assertOk();

        $queries = [];
        \Illuminate\Support\Facades\DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $this->get('/')->assertOk();

        $this->assertLessThanOrEqual(1, count($queries), implode("\n", $queries));
    }

    public function test_the_footer_links_the_public_pages(): void
    {
        $this->get('/')->assertOk()
            ->assertSee(route('support'), false)
            ->assertSee(route('privacy-policy'), false)
            ->assertSee(route('terms-of-service'), false);
    }

    public function test_the_public_text_pages_carry_the_same_nav(): void
    {
        foreach (['support', 'privacy-policy', 'terms-of-service'] as $page) {
            $this->get(route($page))->assertOk()
                ->assertSee('id="welcome-menu"', false)
                ->assertSee('href="' . route('terms-of-service') . '"', false);
        }
    }

    public function test_someone_signed_in_gets_their_way_back_in(): void
    {
        $this->actingAs($this->userWith())->get('/')
            ->assertOk()
            ->assertSee('Open dashboard')
            ->assertSee(route('dashboard'), false)
            ->assertDontSee('Create an account');
    }

    public function test_the_login_and_register_pages_carry_the_brand_and_link_to_each_other(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('Welcome back')
            ->assertSee(route('register'), false);

        $this->get('/register')->assertOk()
            ->assertSee('Create your account')
            ->assertSee('name="first_name"', false)
            ->assertSee(route('login'), false);

        $this->get('/forgot-password')->assertOk()->assertSee('Forgot your password?');
    }
}
