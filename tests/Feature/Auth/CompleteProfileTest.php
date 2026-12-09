<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// A first "Continue with Google" lands on "Complete your profile" and cannot go further
// until a correct name is given.
class CompleteProfileTest extends TestCase
{
    use RefreshDatabase;

    private function incomplete(): User
    {
        return User::factory()->profileIncomplete()->create(['first_name' => 'Ana', 'last_name' => 'Reyes']);
    }

    public function test_an_incomplete_user_is_sent_to_the_form_from_every_gated_page(): void
    {
        $this->actingAs($this->incomplete());

        foreach (['/dashboard', '/profile', '/notifications', '/users'] as $url) {
            $this->get($url)->assertRedirect(route('profile.complete'));
        }
    }

    public function test_a_script_request_gets_a_403_not_a_redirect(): void
    {
        $this->actingAs($this->incomplete())
            ->getJson('/notifications/feed')
            ->assertForbidden();
    }

    public function test_the_form_is_prefilled_with_the_name_google_gave(): void
    {
        $this->actingAs($this->incomplete())
            ->get(route('profile.complete'))
            ->assertOk()
            ->assertSee('name="first_name"', false)
            ->assertSee('name="last_name"', false)
            ->assertSee('value="Ana"', false)
            ->assertSee('value="Reyes"', false);
    }

    public function test_saving_completes_the_profile_and_opens_the_app(): void
    {
        $user = $this->incomplete();

        $this->actingAs($user)
            ->post(route('profile.complete.store'), ['first_name' => 'Ana Marie', 'last_name' => 'Reyes'])
            ->assertRedirect(route('dashboard', absolute: false));

        $user->refresh();
        $this->assertSame('Ana Marie', $user->first_name);
        $this->assertNotNull($user->profile_completed_at);

        $this->get('/dashboard')->assertOk();
    }

    public function test_both_names_are_required(): void
    {
        $user = $this->incomplete();

        $this->actingAs($user)
            ->post(route('profile.complete.store'), ['first_name' => '', 'last_name' => ''])
            ->assertSessionHasErrors(['first_name', 'last_name']);

        $this->assertNull($user->fresh()->profile_completed_at);
        $this->get('/dashboard')->assertRedirect(route('profile.complete'));
    }

    public function test_a_complete_user_is_not_held_and_the_form_sends_them_on(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertOk();
        $this->get(route('profile.complete'))->assertRedirect(route('dashboard'));
    }

    public function test_a_complete_user_cannot_overwrite_their_details_through_the_form(): void
    {
        $user = User::factory()->create(['first_name' => 'Kept', 'last_name' => 'Name']);

        $this->actingAs($user)
            ->post(route('profile.complete.store'), ['first_name' => 'X', 'last_name' => 'Y'])
            ->assertRedirect(route('dashboard'));

        $this->assertSame('Kept', $user->fresh()->first_name);
    }

    public function test_the_form_needs_a_login(): void
    {
        $this->get(route('profile.complete'))->assertRedirect(route('login'));
        $this->post(route('profile.complete.store'))->assertRedirect(route('login'));
    }

    public function test_an_incomplete_user_can_still_log_out(): void
    {
        $this->actingAs($this->incomplete())->post(route('logout'))->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_the_other_ways_to_get_an_account_are_complete_from_the_start(): void
    {
        $this->post('/register', [
            'first_name' => 'Test', 'last_name' => 'User', 'email' => 'reg@example.com',
            'password' => 'Password123!', 'password_confirmation' => 'Password123!',
        ]);
        $this->assertNotNull(User::where('email', 'reg@example.com')->value('profile_completed_at'));

        $this->seedPermissions();
        $id = User::createUser([
            'first_name' => 'A', 'last_name' => 'B', 'email' => 'admin-made@example.com', 'password' => 'password123',
        ], [DB::table('roles')->value('id')]);
        $this->assertNotNull(User::find($id)->profile_completed_at);
    }
}
