<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'first_name' => 'Test',
                'last_name' => 'User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'first_name' => 'Test',
                'last_name' => 'User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        // Users are soft deleted now, like dishes: the row stays, flagged.
        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
        $this->assertNotSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_the_page_shows_who_is_signed_in(): void
    {
        $user = User::factory()->create(['first_name' => 'Maria', 'last_name' => 'Santos']);

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('Maria Santos')
            ->assertSee('MS')
            ->assertSee('Member since')
            ->assertSee('Save changes')
            ->assertSee('Update password');
    }

    public function test_a_saved_profile_says_so_and_the_name_and_email_are_tidied(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/profile', ['first_name' => '  Ma.   Cristina ', 'last_name' => "De la Cruz-O'Brien", 'email' => '  Maria@Example.COM '])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile')
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertSame('Ma. Cristina', $user->first_name);
        $this->assertSame("De la Cruz-O'Brien", $user->last_name);
        $this->assertSame('maria@example.com', $user->email);
    }

    public function test_saving_nothing_new_changes_nothing_and_says_so(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/profile', ['first_name' => $user->first_name, 'last_name' => $user->last_name, 'email' => strtoupper($user->email)])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('info')
            ->assertSessionMissing('success');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    /** @dataProvider refusedDetails */
    public function test_details_that_break_a_rule_are_refused(array $input, string $field): void
    {
        $user = User::factory()->create(['first_name' => 'Keep', 'last_name' => 'Me']);
        $input += ['first_name' => 'Test', 'last_name' => 'User', 'email' => 'test@example.com'];

        $this->actingAs($user)->from('/profile')->patch('/profile', $input)
            ->assertSessionHasErrors($field)
            ->assertRedirect('/profile');

        $this->assertSame('Keep', $user->refresh()->first_name);
    }

    public static function refusedDetails(): array
    {
        return [
            'first name empty' => [['first_name' => ''], 'first_name'],
            'first name only spaces' => [['first_name' => '   '], 'first_name'],
            'first name with a digit' => [['first_name' => 'Test2'], 'first_name'],
            'last name with markup' => [['last_name' => '<b>User</b>'], 'last_name'],
            'last name starts with a symbol' => [['last_name' => '-User'], 'last_name'],
            'name too long' => [['first_name' => str_repeat('a', 101)], 'first_name'],
            'email empty' => [['email' => ''], 'email'],
            'email without a domain' => [['email' => 'test@'], 'email'],
            'email with a space inside' => [['email' => 'te st@example.com'], 'email'],
            'email too long' => [['email' => str_repeat('a', 250) . '@example.com'], 'email'],
        ];
    }

    public function test_names_with_accents_and_marks_are_accepted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/profile', ['first_name' => 'José Ñoño', 'last_name' => 'Muñoz', 'email' => $user->email])
            ->assertSessionHasNoErrors();

        $this->assertSame('José Ñoño', $user->refresh()->first_name);
    }

    public function test_an_email_of_another_account_is_refused_even_a_closed_one(): void
    {
        $user = User::factory()->create();
        $closed = User::factory()->create(['email' => 'closed@example.com']);
        User::deleteUser((int) $closed->id);

        $this->actingAs($user)->from('/profile')
            ->patch('/profile', ['first_name' => 'Test', 'last_name' => 'User', 'email' => 'Closed@Example.com'])
            ->assertSessionHasErrors('email');

        $this->assertNotSame('closed@example.com', $user->refresh()->email);
    }

    public function test_the_wrong_password_for_deleting_gets_a_plain_message(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/profile')
            ->delete('/profile', ['password' => ''])
            ->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertNotNull($user->fresh());
    }

    public function test_the_password_form_refuses_the_password_already_in_use(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/profile')
            ->put('/password', ['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrorsIn('updatePassword', 'password');
    }

    public function test_a_changed_password_goes_back_to_the_profile_with_a_message(): void
    {
        $user = User::factory()->create();

        // No referer on purpose: the answer is the profile by name, never "back".
        $this->actingAs($user)
            ->put('/password', ['current_password' => 'password', 'password' => 'Fresh-pass1', 'password_confirmation' => 'Fresh-pass1'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile')
            ->assertSessionHas('success');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Fresh-pass1', $user->refresh()->password));
    }

    public function test_guessing_the_current_password_is_limited(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 6) as $try) {
            $this->actingAs($user)->from('/profile')
                ->put('/password', ['current_password' => 'wrong-' . $try, 'password' => 'Fresh-pass1', 'password_confirmation' => 'Fresh-pass1'])
                ->assertSessionHasErrorsIn('updatePassword', 'current_password');
        }

        $this->actingAs($user)->put('/password', ['current_password' => 'password', 'password' => 'Fresh-pass1', 'password_confirmation' => 'Fresh-pass1'])
            ->assertStatus(429);
    }

    public function test_sign_up_and_complete_profile_use_the_same_name_rule(): void
    {
        $this->post('/register', [
            'first_name' => 'Pat3', 'last_name' => 'Cook', 'email' => 'pat@example.com',
            'password' => 'Password123!', 'password_confirmation' => 'Password123!',
        ])->assertSessionHasErrors('first_name');

        // An upper case email is not a mistake: it is saved in lower case.
        $this->post('/register', [
            'first_name' => 'Pat', 'last_name' => 'Cook', 'email' => 'Pat@Example.com',
            'password' => 'Password123!', 'password_confirmation' => 'Password123!',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'pat@example.com']);

        $google = User::factory()->profileIncomplete()->create();
        $this->actingAs($google)->post(route('profile.complete.store'), ['first_name' => '<i>', 'last_name' => 'Cook'])
            ->assertSessionHasErrors('first_name');
        $this->assertNull($google->refresh()->profile_completed_at);
    }
}
