<?php

namespace Tests\Feature;

use App\Jobs\SendInvitations;
use App\Mail\InvitationMail;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class UserInvitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    private function role(string $name, string ...$permissions): int
    {
        $this->seedPermissions();

        $role = Role::findOrCreate($name, 'web');
        $role->givePermissionTo($permissions);

        return (int) $role->id;
    }

    // The request body: one row per address, all with the same role.
    private function rows(mixed $roleId, string ...$emails): array
    {
        return ['invites' => array_map(fn (string $email) => ['email' => $email, 'role_id' => $roleId], $emails)];
    }

    // Send one invite as $admin, sign out, and return the token from the emailed link.
    private function invite(User $admin, int $roleId, string $email = 'new@example.com'): string
    {
        $this->actingAs($admin)->postJson(route('users.invite'), $this->rows($roleId, $email))->assertOk();
        auth()->logout();

        $mail = Mail::sent(InvitationMail::class)->last();
        parse_str(parse_url($mail->link, PHP_URL_QUERY), $query);

        return $query['invite'];
    }

    private function register(?string $token, string $email = 'new@example.com')
    {
        return $this->post(route('register'), array_filter([
            'invite_token' => $token,
            'first_name' => 'New',
            'last_name' => 'Person',
            'email' => $email,
            'password' => 'Passw0rd!',
            'password_confirmation' => 'Passw0rd!',
        ]));
    }

    public function test_each_person_is_invited_with_their_own_role_and_registered_ones_are_skipped(): void
    {
        $customer = $this->role(Role::CUSTOMER);
        $cashier = $this->role('Cashier', 'view audit-logs');
        $admin = $this->superAdmin();
        User::factory()->create(['email' => 'Taken@example.com']);
        User::factory()->create(['email' => 'gone@example.com'])->delete();
        $accounts = User::withTrashed()->count();

        $body = $this->rows($customer, 'NEW@example.com', 'taken@example.com', 'gone@example.com', '');
        $body['invites'][] = ['email' => 'two@example.com', 'role_id' => (string) $cashier];

        $this->actingAs($admin)
            ->postJson(route('users.invite'), $body)
            ->assertOk()
            ->assertJsonFragment(['status' => 'success']);

        Mail::assertSentCount(2);
        Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail) => $mail->hasTo('two@example.com') && $mail->role === 'Cashier');
        $this->assertSame(
            ['new@example.com' => $customer, 'two@example.com' => $cashier],
            DB::table('invitations')->orderBy('email')->pluck('role_id', 'email')->map(fn ($id) => (int) $id)->all(),
        );
        // Inviting creates no account.
        $this->assertSame($accounts, User::withTrashed()->count());
    }

    public function test_a_long_list_is_sent_in_batches(): void
    {
        Queue::fake();
        $emails = array_map(fn (int $n) => "p{$n}@example.com", range(1, 45));

        $this->actingAs($this->superAdmin())
            ->postJson(route('users.invite'), $this->rows($this->role(Role::CUSTOMER), ...$emails))
            ->assertOk()
            ->assertJsonFragment(['message' => '45 invites sent.']);

        $this->assertSame([20, 20, 5], Queue::pushed(SendInvitations::class)->map(fn (SendInvitations $job) => count($job->links))->all());
        $this->assertSame(45, DB::table('invitations')->count());
    }

    public function test_nothing_is_sent_for_bad_or_already_registered_input(): void
    {
        $roleId = $this->role(Role::CUSTOMER);
        $this->actingAs($this->superAdmin());
        User::factory()->create(['email' => 'taken@example.com']);

        // More requests than the throttle allows.
        $this->withoutMiddleware(ThrottleRequests::class);

        $bad = [
            [],
            ['invites' => 'a@example.com'],
            ['invites' => ['a@example.com']],
            ['invites' => [['role_id' => $roleId, 'email' => ['a@example.com']]]],
            $this->rows($roleId, ''),
            $this->rows($roleId, 'not-an-address'),
            $this->rows($roleId, 'ok@example.com', 'nope'),
            $this->rows($roleId, 'twice@example.com', 'TWICE@example.com'),
            $this->rows($roleId, 'taken@example.com'),
            $this->rows(null, 'ok@example.com'),
            $this->rows(999999, 'ok@example.com'),
            $this->rows(['1'], 'ok@example.com'),
            $this->rows('abc', 'ok@example.com'),
        ];

        foreach ($bad as $body) {
            $this->postJson(route('users.invite'), $body)->assertStatus(422);
        }

        Mail::assertNothingSent();
    }

    public function test_inviting_needs_create_users_and_a_role_you_hold_yourself(): void
    {
        $cashier = $this->role('Cashier', 'view audit-logs');
        $superAdmin = $this->role(Role::SUPER_ADMIN);

        $this->actingAs($this->userWith('view users'))
            ->postJson(route('users.invite'), $this->rows($cashier, 'new@example.com'))
            ->assertForbidden();

        $this->actingAs($this->userWith('create users'));

        foreach ([$cashier, $superAdmin] as $roleId) {
            $this->postJson(route('users.invite'), $this->rows($roleId, 'new@example.com'))
                ->assertJsonValidationErrors('invites.0.role_id');
        }

        Mail::assertNothingSent();
    }

    public function test_the_link_registers_once_with_the_invited_role_only(): void
    {
        $this->role(Role::CUSTOMER);
        $token = $this->invite($this->superAdmin(), $this->role('Cashier', 'view audit-logs'));

        $this->register($token)->assertSessionHasNoErrors();

        $this->assertSame(['Cashier'], User::where('email', 'new@example.com')->first()->getRoleNames()->all());
        $this->assertSame(0, DB::table('invitations')->count());

        // Even after the account moves to another address, the link stays used up.
        User::where('email', 'new@example.com')->update(['email' => 'moved@example.com']);
        auth()->logout();

        $this->register($token)->assertSessionHasErrors('email');
        $this->assertFalse(User::where('email', 'new@example.com')->exists());
    }

    public function test_a_link_works_only_for_its_address(): void
    {
        $token = $this->invite($this->superAdmin(), $this->role('Cashier', 'view audit-logs'));

        $this->register($token, 'someone-else@example.com')->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame(1, DB::table('invitations')->count());
    }

    public function test_an_expired_replaced_or_withdrawn_invite_creates_nothing(): void
    {
        $cashier = $this->role('Cashier', 'view audit-logs');
        $admin = $this->superAdmin();

        $expired = $this->invite($admin, $cashier);
        $this->travel(8)->days();
        $this->register($expired)->assertSessionHasErrors('email');
        $this->travelBack();

        $replaced = $this->invite($admin, $cashier);
        $current = $this->invite($admin, $cashier);
        $this->register($replaced)->assertSessionHasErrors('email');

        // The sender lost that access after sending.
        $admin->syncRoles([]);
        $this->register($current)->assertSessionHasErrors('email');

        $this->assertFalse(User::where('email', 'new@example.com')->exists());
    }

    public function test_the_list_shows_pending_invites_expired_ones_too(): void
    {
        $cashier = $this->role('Cashier', 'view audit-logs');
        $admin = $this->superAdmin();
        $this->invite($admin, $cashier, 'old@example.com');
        $this->travel(8)->days();
        $this->invite($admin, $cashier, 'fresh@example.com');
        $this->invite($admin, $cashier, 'joined@example.com');
        // Got an account some other way: the invite can never be used.
        User::factory()->create(['email' => 'joined@example.com']);

        $rows = $this->actingAs($admin)->getJson(route('invitations.index'))->assertOk()->json('invitations');

        $this->assertSame(['fresh@example.com', 'old@example.com'], array_column($rows, 'email'));
        $this->assertStringContainsString('Cashier', $rows[0]['details']);
        $this->assertStringContainsString('expires ', $rows[0]['details']);
        $this->assertStringContainsString('expired ', $rows[1]['details']);
        $this->assertNotNull($rows[0]['cancel_url']);
    }

    public function test_resend_replaces_the_link_and_restarts_the_clock(): void
    {
        $cashier = $this->role('Cashier', 'view audit-logs');
        $admin = $this->superAdmin();
        $old = $this->invite($admin, $cashier);
        $this->travel(8)->days();

        $id = (int) DB::table('invitations')->value('invitation_id');
        $this->actingAs($admin)->postJson(route('invitations.resend', $id))->assertOk();
        auth()->logout();

        parse_str(parse_url(Mail::sent(InvitationMail::class)->last()->link, PHP_URL_QUERY), $query);
        $this->assertNotSame($old, $query['invite']);

        $this->register($old)->assertSessionHasErrors('email');
        $this->register($query['invite'])->assertSessionHasNoErrors();
        $this->assertSame(['Cashier'], User::where('email', 'new@example.com')->first()->getRoleNames()->all());

        // Used up: nothing left to resend or cancel.
        $this->actingAs($admin)->postJson(route('invitations.resend', $id))->assertNotFound();
    }

    public function test_cancel_kills_the_link(): void
    {
        $admin = $this->superAdmin();
        $token = $this->invite($admin, $this->role('Cashier', 'view audit-logs'));

        $this->actingAs($admin)
            ->deleteJson(route('invitations.destroy', DB::table('invitations')->value('invitation_id')))
            ->assertOk();
        auth()->logout();

        $this->register($token)->assertSessionHasErrors('email');
        $this->assertFalse(User::where('email', 'new@example.com')->exists());
    }

    public function test_pending_invites_need_create_users_and_the_access_they_give(): void
    {
        $this->invite($this->superAdmin(), $this->role('Cashier', 'view audit-logs'));
        $id = DB::table('invitations')->value('invitation_id');
        $hash = DB::table('invitations')->value('token_hash');

        $this->actingAs($this->userWith('view users'));
        $this->getJson(route('invitations.index'))->assertForbidden();
        $this->postJson(route('invitations.resend', $id))->assertForbidden();
        $this->deleteJson(route('invitations.destroy', $id))->assertForbidden();

        // May invite, but does not hold what a Cashier holds.
        $this->actingAs($this->userWith('create users'));
        $this->getJson(route('invitations.index'))->assertOk()
            ->assertJsonPath('invitations.0.resend_url', null)
            ->assertJsonPath('invitations.0.cancel_url', null);
        $this->postJson(route('invitations.resend', $id))->assertForbidden();
        $this->deleteJson(route('invitations.destroy', $id))->assertForbidden();

        $this->assertSame($hash, DB::table('invitations')->value('token_hash'));
    }

    public function test_the_register_page_follows_the_invite(): void
    {
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
        $admin = $this->superAdmin();
        $customer = $this->invite($admin, $this->role(Role::CUSTOMER), 'customer@example.com');
        $cashier = $this->invite($admin, $this->role('Cashier', 'view audit-logs'), 'cashier@example.com');

        $this->get(route('register', ['invite' => $customer]))->assertOk()
            ->assertSee('value="customer@example.com"', false)
            ->assertSee(route('google.redirect'));

        // Google is offered for every role; the invite rides along in the link.
        $this->get(route('register', ['invite' => $cashier]))->assertOk()
            ->assertSee($cashier)
            ->assertSee(route('google.redirect', ['invite' => $cashier]), false);

        // A dead invite gets the warning and no Google button (it would sign up a Customer).
        $this->get(route('register', ['invite' => 'wrong']))->assertOk()
            ->assertSee('no longer valid')
            ->assertDontSee(route('google.redirect'));
        $this->get(route('register', ['invite' => ['x']]))->assertOk();
    }

    // Make Socialite hand back this Google profile.
    private function google(string $email): void
    {
        $profile = ['sub' => 'g-9', 'email' => $email, 'name' => 'Ana Reyes', 'given_name' => 'Ana', 'family_name' => 'Reyes', 'email_verified' => true];
        $provider = \Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('user')->andReturn(
            (new \Laravel\Socialite\Two\User)->setRaw($profile)->map(['id' => 'g-9', 'name' => 'Ana Reyes', 'email' => $email])
        );
        \Laravel\Socialite\Facades\Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_an_invited_person_signs_up_with_google_and_gets_the_role_of_the_invite(): void
    {
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
        $roleId = $this->role('Cashier', 'view audit-logs');
        $token = $this->invite($this->superAdmin(), $roleId, 'ana@example.com');

        $this->google('Ana@Example.com');

        $this->withSession(['google_invite' => $token])->get(route('google.callback'))->assertRedirect();

        $user = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['Cashier'], $user->getRoleNames()->all());
        $this->assertSame('g-9', $user->google_id);
        $this->assertSame(0, DB::table('invitations')->count());
    }

    public function test_the_redirect_keeps_the_invite_in_the_session_and_a_plain_one_clears_it(): void
    {
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);

        $this->get(route('google.redirect', ['invite' => 'tok']))->assertRedirect();
        $this->assertSame('tok', session('google_invite'));

        $this->get(route('google.redirect'))->assertRedirect();
        $this->assertNull(session('google_invite'));
    }

    public function test_google_refuses_an_invite_for_another_address_and_leaves_it_unused(): void
    {
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
        $token = $this->invite($this->superAdmin(), $this->role('Cashier', 'view audit-logs'), 'ana@example.com');
        $this->google('someone-else@example.com');

        $this->withSession(['google_invite' => $token])->get(route('google.callback'))
            ->assertRedirect(route('register', ['invite' => $token]))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNull(User::where('email', 'someone-else@example.com')->first());
        $this->assertSame(1, DB::table('invitations')->count());
    }

    public function test_google_never_turns_a_dead_invite_into_a_customer(): void
    {
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
        $this->seedPermissions();
        $this->google('ana@example.com');

        $this->withSession(['google_invite' => 'not-a-real-token'])->get(route('google.callback'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNull(User::where('email', 'ana@example.com')->first());
    }

    public function test_the_invite_is_asked_again_when_google_comes_back(): void
    {
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
        $admin = $this->superAdmin();
        $token = $this->invite($admin, $this->role('Cashier', 'view audit-logs'), 'ana@example.com');
        $admin->delete();
        $this->google('ana@example.com');

        $this->withSession(['google_invite' => $token])->get(route('google.callback'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNull(User::where('email', 'ana@example.com')->first());
    }

    public function test_the_email_renders_the_inviter_role_and_link(): void
    {
        $link = route('register', ['invite' => 'abc']);

        (new InvitationMail('Ana Cruz', $link, 'Cashier'))
            ->assertSeeInHtml('Ana Cruz')
            ->assertSeeInHtml('Cashier')
            ->assertSeeInHtml($link, false);
    }

    public function test_emails_are_from_the_app_name_and_carry_the_logo(): void
    {
        // A real mailer (the array transport) instead of setUp()'s fake: the message itself is checked.
        Mail::swap(new MailManager(app()));
        config(['mail.default' => 'array', 'mail.from.name' => 'Laravel']);

        $sent = Mail::to('ana@example.com')->send(new InvitationMail('Ana Cruz', 'http://localhost/register', 'Cashier'))->getOriginalMessage();

        $this->assertSame(Setting::appName(), $sent->getFrom()[0]->getName());
        $this->assertCount(1, $sent->getAttachments());
        $this->assertStringContainsString('cid:', $sent->getHtmlBody());
    }

    public function test_the_password_reset_email_uses_the_same_frame(): void
    {
        config(['app.name' => 'Laravel']);

        $html = (string) (new ResetPassword('token'))->toMail(User::factory()->create())->render();

        $this->assertStringContainsString(Setting::appName(), $html);
        $this->assertStringNotContainsString('Laravel', $html);
    }
}
