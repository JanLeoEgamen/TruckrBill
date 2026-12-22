<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Does the platform boot and draw? Every page that exists is opened as a guest, as a Super Admin and as
// someone who signed up themselves (Customer, no permissions), and each must answer what its gate says.
// A route whose controller or view was removed (or never written) fails here first, with its URL.
class PlatformSmokeTest extends TestCase
{
    use RefreshDatabase;

    // Pages anyone may open.
    private const PUBLIC_PAGES = ['/', '/login', '/register', '/forgot-password', '/support', '/privacy-policy', '/terms-of-service'];

    // Pages behind a permission: URL => the permission its controller asks for.
    private const STAFF_PAGES = [
        '/users' => 'view users',
        '/roles' => 'view roles',
        '/settings' => 'view settings',
        '/audit-logs' => 'view audit-logs',
        '/announcements' => 'send announcements',
    ];

    // Pages every signed-in person may open (no permission).
    private const SIGNED_IN_PAGES = ['/dashboard', '/profile', '/notifications'];

    public function test_public_pages_draw_for_a_guest(): void
    {
        foreach (self::PUBLIC_PAGES as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_signed_in_pages_send_a_guest_to_the_login(): void
    {
        foreach ([...self::SIGNED_IN_PAGES, ...array_keys(self::STAFF_PAGES)] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_every_page_draws_for_a_super_admin(): void
    {
        $admin = $this->superAdmin();

        foreach ([...self::SIGNED_IN_PAGES, ...array_keys(self::STAFF_PAGES)] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_the_table_feeds_answer_for_a_super_admin(): void
    {
        $admin = $this->superAdmin();

        foreach (['/users', '/roles', '/audit-logs'] as $url) {
            $this->actingAs($admin)->getJson($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        }
    }

    public function test_the_customer_role_opens_its_pages_and_is_kept_out_of_staff_pages(): void
    {
        $this->seedPermissions();

        $customer = User::factory()->create();
        $customer->assignRole(Role::CUSTOMER);

        foreach (self::SIGNED_IN_PAGES as $url) {
            $this->actingAs($customer)->get($url)->assertOk();
        }

        foreach (array_keys(self::STAFF_PAGES) as $url) {
            $this->actingAs($customer)->get($url)->assertForbidden();
        }
    }

    public function test_each_staff_page_needs_exactly_its_permission(): void
    {
        foreach (self::STAFF_PAGES as $url => $permission) {
            $this->actingAs($this->userWith($permission))->get($url)->assertOk();
            $this->actingAs($this->userWith())->get($url)->assertForbidden();
        }
    }

    public function test_the_sidebar_only_links_pages_that_exist(): void
    {
        $html = $this->actingAs($this->superAdmin())->get('/dashboard')->assertOk()->getContent();

        // No link to a feature this platform does not have.
        foreach (['/menu', '/orders', '/payments', '/dishes', '/analytics', '/companies'] as $gone) {
            $this->assertStringNotContainsString('href="' . url($gone) . '"', $html, $gone);
        }

        foreach (['/users', '/roles', '/settings', '/audit-logs'] as $link) {
            $this->assertStringContainsString('href="' . url($link) . '"', $html, $link);
        }
    }
}
