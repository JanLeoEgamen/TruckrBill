<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Deleting your own account from the Profile page (known-issues F19): it is a soft delete, the
// page says so, and it drops the roles like the Users page does.
class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        $this->seedPermissions();

        $user = User::factory()->create();
        $user->assignRole(Role::CUSTOMER);

        return $user;
    }

    private function deleteOwnAccount(User $user)
    {
        return $this->actingAs($user)->from('/profile')->delete('/profile', ['password' => 'password']);
    }

    public function test_the_warnings_say_what_really_happens(): void
    {
        $this->actingAs($this->customer())->get('/profile')
            ->assertOk()
            ->assertSee('Your account details are kept')
            ->assertDontSee('permanently delete');
    }

    public function test_deleting_your_account_drops_its_roles(): void
    {
        $user = $this->customer();

        $this->deleteOwnAccount($user)->assertRedirect('/');

        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $user->id, 'model_type' => User::class]);
        $this->assertGuest();
    }
}
