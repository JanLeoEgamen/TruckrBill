<?php

namespace Tests\Feature;

use App\Models\DriverPass;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// The driver pass: a company's one login link, a PIN per driver, and the driver's own trips. The driver
// has no account, so the PIN, the link and the phone's cookie are all there is to check.
class DriverPassTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    private string $token = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMN';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->makeTruckingData();
    }

    /* -------- helpers -------- */

    // An account of the Sample Trucking company with the permission, or of no company at all.
    private function account(bool $withCompany = true, string ...$permissions): User
    {
        $user = $this->userWith(...($permissions ?: ['manage drivers']));

        if ($withCompany) {
            DB::table('users')->where('id', $user->id)->update(['trucker_id' => $this->truckerId]);
        }

        return $user->fresh();
    }

    private function driver(string $name, array $more = []): int
    {
        return (int) DB::table('drivers')->insertGetId($more + [
            'code' => 'TST-D' . random_int(100, 999) . random_int(10, 99), 'trucker_id' => $this->truckerId, 'name' => $name, 'role' => 'Driver',
        ]);
    }

    private function company(string $code): int
    {
        return (int) DB::table('truckers')->insertGetId(['code' => $code, 'company_name' => $code . ' Trucking']);
    }

    private function link(?int $company = null, ?string $token = null): string
    {
        $token ??= $this->token;
        DB::table('driver_links')->insert(['trucker_id' => $company ?? $this->truckerId, 'token' => $token, 'created_at' => now(), 'updated_at' => now()]);

        return $token;
    }

    private function withPin(int $driverId, string $pin = '482916'): int
    {
        DriverPass::setPin($driverId, $pin);

        return $driverId;
    }

    // Signs the driver in through the page, and keeps the phone's cookie for the next requests.
    private function signIn(int $driverId, string $pin = '482916', ?string $token = null)
    {
        $response = $this->post(route('driver.sign-in', $token ?? $this->token), ['driver' => $driverId, 'pin' => $pin]);

        if ($cookie = $response->getCookie(DriverPass::COOKIE)) {
            $this->withCookie(DriverPass::COOKIE, $cookie->getValue());
        }

        return $response;
    }

    private function signOutPhone(): void
    {
        $this->defaultCookies = [];
    }

    // A confirmed trip for today unless the test says otherwise.
    private function booked(array $attributes = []): int
    {
        return $this->trip($attributes + ['status' => 'confirmed', 'delivery_date' => today()->toDateString()]);
    }

    private function stop(int $tripId, string $code = '100'): void
    {
        DB::table('trip_stops')->insert([
            'trip_id' => $tripId, 'store_id' => DB::table('stores')->where('code', $code)->value('id'), 'depot_id' => $this->depotId,
            'delivery_date' => today()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /* -------- the trucker: the link -------- */

    public function test_a_trucker_makes_replaces_and_turns_off_the_link(): void
    {
        $this->actingAs($this->account());

        $this->post(route('my-drivers.link.store'))->assertSessionHasNoErrors();
        $first = DB::table('driver_links')->where('trucker_id', $this->truckerId)->value('token');
        $this->assertSame(40, strlen($first));

        $this->get(route('my-drivers.index'))->assertOk()->assertSee(route('driver.login', $first));

        $this->post(route('my-drivers.link.store'))->assertSessionHasNoErrors();
        $second = DB::table('driver_links')->where('trucker_id', $this->truckerId)->value('token');
        $this->assertNotSame($first, $second);
        $this->assertSame(1, DB::table('driver_links')->count());

        // The old address is dead, the new one answers.
        $this->get(route('driver.login', $first))->assertNotFound();
        $this->get(route('driver.login', $second))->assertOk();

        $this->delete(route('my-drivers.link.destroy'))->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('driver_links')->count());
        $this->get(route('driver.login', $second))->assertNotFound();
    }

    public function test_every_trucker_action_needs_the_permission_and_a_company(): void
    {
        $id = $this->driver('Pedro Cruz');
        $routes = [
            ['post', route('my-drivers.link.store'), []],
            ['delete', route('my-drivers.link.destroy'), []],
            ['post', route('my-drivers.sign-out'), []],
            ['put', route('my-drivers.pin.update', $id), ['pin' => '482916']],
            ['delete', route('my-drivers.pin.destroy', $id), []],
            ['post', route('my-drivers.pin.unlock', $id), []],
        ];

        $without = $this->userWith('view masterlists', 'edit masterlists');
        $noCompany = $this->account(false);

        foreach ($routes as [$method, $url, $data]) {
            $this->actingAs($without)->{$method}($url, $data)->assertForbidden();
            $this->actingAs($noCompany)->{$method}($url, $data)->assertForbidden();
        }

        $this->assertSame(0, DB::table('driver_links')->count());
        $this->assertSame(0, DB::table('driver_pins')->count());
    }

    public function test_another_companys_driver_cannot_be_touched(): void
    {
        $other = $this->driver('Other Driver', ['trucker_id' => $this->company('BBB')]);
        $this->actingAs($this->account());

        $this->put(route('my-drivers.pin.update', $other), ['pin' => '482916'])->assertNotFound();
        $this->delete(route('my-drivers.pin.destroy', $other))->assertNotFound();
        $this->post(route('my-drivers.pin.unlock', $other))->assertNotFound();

        $this->assertSame(0, DB::table('driver_pins')->count());
    }

    /* -------- the trucker: the PIN -------- */

    public function test_a_pin_is_stored_hashed_and_never_filled_back_in(): void
    {
        $id = $this->driver('Pedro Cruz');
        $this->actingAs($this->account())->put(route('my-drivers.pin.update', $id), ['pin' => '482916'])->assertSessionHasNoErrors();

        $hash = DB::table('driver_pins')->where('driver_id', $id)->value('pin_hash');
        $this->assertNotSame('482916', $hash);
        $this->assertTrue(password_verify('482916', $hash));

        // A refused PIN is not flashed back into the form.
        $this->from(route('my-drivers.index'))->put(route('my-drivers.pin.update', $id), ['pin' => '123456', '_dialog' => 'pin-driver-' . $id])
            ->assertSessionHasErrors('pin')
            ->assertSessionHas('_old_input._dialog')->assertSessionMissing('_old_input.pin');
    }

    public function test_the_saved_pin_can_be_read_again_by_its_company_only(): void
    {
        $id = $this->driver('Pedro Cruz');
        $this->actingAs($this->account())->put(route('my-drivers.pin.update', $id), ['pin' => '482916']);

        // Encrypted at rest, not the plain PIN, and never in the page: it comes when asked for.
        $stored = DB::table('driver_pins')->where('driver_id', $id)->value('pin_encrypted');
        $this->assertNotNull($stored);
        $this->assertStringNotContainsString('482916', $stored);
        $this->get(route('my-drivers.index'))->assertDontSee('482916')->assertSee('Show PIN')->assertSee('data-pin-reveal', false);

        $this->post(route('my-drivers.pin.reveal', $id))->assertOk()->assertJson(['status' => 'success', 'pin' => '482916'])
            ->assertHeader('Cache-Control', 'no-store, private');

        // A PIN given before the copy existed has nothing to show; another company's driver does not exist.
        DB::table('driver_pins')->where('driver_id', $id)->update(['pin_encrypted' => null]);
        $this->post(route('my-drivers.pin.reveal', $id))->assertNotFound()->assertJson(['status' => 'failed']);
        $this->get(route('my-drivers.index'))->assertSee('Not saved');

        $other = $this->driver('Other Driver', ['trucker_id' => $this->company('BBB')]);
        $this->withPin($other);
        $this->post(route('my-drivers.pin.reveal', $other))->assertNotFound();
    }

    public function test_turning_a_pin_off_forgets_the_saved_copy_and_a_helper_has_none(): void
    {
        $id = $this->withPin($this->driver('Pedro Cruz'));
        $helper = $this->driver('Helper Cruz', ['role' => 'Crew']);
        $this->actingAs($this->account());

        $this->delete(route('my-drivers.pin.destroy', $id));
        $this->assertNull(DB::table('driver_pins')->where('driver_id', $id)->value('pin_encrypted'));
        $this->assertNull(DriverPass::revealPin($id));
        $this->post(route('my-drivers.pin.reveal', $helper))->assertNotFound();
    }

    public function test_generate_all_gives_a_pin_to_every_driver_without_one_only(): void
    {
        $has = $this->withPin($this->driver('Has Pin'));
        $none = $this->driver('No Pin');
        $off = $this->withPin($this->driver('Off Pin'));
        DriverPass::turnOff($off);
        $helper = $this->driver('Helper Cruz', ['role' => 'Crew']);
        $other = $this->driver('Other Driver', ['trucker_id' => $this->company('BBB')]);
        $version = DB::table('driver_pins')->where('driver_id', $has)->value('session_version');

        $this->actingAs($this->account())->post(route('my-drivers.pin.generate'))->assertSessionHas('success');

        foreach ([$none, $off] as $id) {
            $pin = DriverPass::revealPin($id);
            $this->assertMatchesRegularExpression('/^\d{6}$/', $pin);
            $this->assertFalse(DriverPass::weak($pin));
            $this->assertSame('ok', DriverPass::check($id, $pin)[0]);
        }

        // The one that had a PIN keeps it and stays signed in; helpers and other companies get nothing.
        $this->assertSame('482916', DriverPass::revealPin($has));
        $this->assertSame($version, DB::table('driver_pins')->where('driver_id', $has)->value('session_version'));
        $this->assertNull(DB::table('driver_pins')->where('driver_id', $helper)->first());
        $this->assertNull(DB::table('driver_pins')->where('driver_id', $other)->first());

        // Nothing left to give: a refusal that says so.
        $this->post(route('my-drivers.pin.generate'))->assertSessionHasErrors('driver');
    }

    public function test_the_pin_buttons_need_the_permission_and_a_company(): void
    {
        $id = $this->withPin($this->driver('Pedro Cruz'));

        $this->actingAs($this->userWith('view masterlists', 'edit masterlists'));
        $this->post(route('my-drivers.pin.reveal', $id))->assertForbidden();
        $this->post(route('my-drivers.pin.generate'))->assertForbidden();

        $this->actingAs($this->account(false));
        $this->post(route('my-drivers.pin.reveal', $id))->assertForbidden();
        $this->post(route('my-drivers.pin.generate'))->assertForbidden();
    }

    public function test_a_weak_or_badly_shaped_pin_is_refused(): void
    {
        $id = $this->driver('Pedro Cruz');
        $this->actingAs($this->account());

        foreach (['111111', '000000', '123456', '654321', '123123', '121212', '4829', '71350', '1234567', 'abcdef', '48 291'] as $pin) {
            $this->put(route('my-drivers.pin.update', $id), ['pin' => $pin])->assertSessionHasErrors('pin');
        }

        $this->assertSame(0, DB::table('driver_pins')->count());

        foreach (['482916', '902746', '713508'] as $pin) {
            $this->put(route('my-drivers.pin.update', $id), ['pin' => $pin])->assertSessionHasNoErrors();
        }
    }

    public function test_a_helper_gets_no_pin(): void
    {
        $id = $this->driver('Helper Cruz', ['role' => 'Crew']);

        $this->actingAs($this->account())->put(route('my-drivers.pin.update', $id), ['pin' => '482916'])->assertSessionHasErrors('driver');

        $this->assertSame(0, DB::table('driver_pins')->count());
    }

    public function test_the_my_drivers_page_shows_who_can_sign_in(): void
    {
        $with = $this->withPin($this->driver('Pedro Cruz'));
        $this->driver('Juan Lopez');
        $this->driver('Helper Cruz', ['role' => 'Crew']);
        $this->link();

        $page = $this->actingAs($this->account())->get(route('my-drivers.index'))->assertOk();

        $page->assertSee('Can sign in')->assertSee('No sign in')->assertSee('Has not signed in yet.')->assertSee('Give a PIN');
        // Never the hash, and a helper has no sign in of its own: one PIN dialog per driver, not per person.
        $page->assertDontSee(DB::table('driver_pins')->where('driver_id', $with)->value('pin_hash'), false);
        $this->assertSame(2, substr_count($page->getContent(), 'name="pin"'));
        // Each of them can make a random PIN (pages/my-drivers.js fills the field).
        $this->assertSame(2, substr_count($page->getContent(), 'data-pin-generate="data-pin-generate"'));
    }

    /* -------- the driver: the link page -------- */

    public function test_the_link_lists_drivers_with_a_pin_by_short_name(): void
    {
        $this->link();
        $this->withPin($this->driver('Pedro Dela Cruz'));
        $this->driver('Juan No Pin');
        $this->withPin($this->driver('Helper Cruz', ['role' => 'Crew']));
        $this->withPin($this->driver('Gone Driver', ['deleted_at' => now()]));
        $this->withPin($this->driver('Other Driver', ['trucker_id' => $this->company('BBB')]));

        $this->get(route('driver.login', $this->token))
            ->assertOk()
            ->assertSee('Sample Trucking')
            ->assertSee('Pedro C.')
            // A stranger with the link sees no full name, no helper, no deleted or other company's driver.
            ->assertDontSee('Dela')
            ->assertDontSee('Juan')
            ->assertDontSee('Helper')
            ->assertDontSee('Gone')
            ->assertDontSee('Other')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_the_driver_pages_have_their_own_header_and_a_form_the_unsaved_guard_leaves_alone(): void
    {
        $this->link();
        $this->withPin($this->driver('Pedro Cruz'));

        $page = $this->get(route('driver.login', $this->token))->assertOk()
            ->assertSee('data-driver-header', false)
            // The sign in form is exempt from the "Reload site?" prompt, since the sixth number submits it.
            ->assertSee('data-unsaved="off"', false)
            ->assertSee('data-pin-company', false)
            // The public pages' menu (Help, Privacy, Terms) is not on a driver's page.
            ->assertDontSee('welcome-menu', false)
            ->assertDontSee(route('privacy-policy'), false)
            ->assertDontSee(route('terms-of-service'), false);

        // The company is printed twice (the heading card and the driver's chip on the PIN step), one <h1> only.
        $this->assertSame(1, substr_count($page->getContent(), '<h1'));
        $this->assertSame(2, substr_count($page->getContent(), 'Sample Trucking'));

        // Signed out the header has no Sign out button; once the phone is signed in it has one, in the header.
        $page->assertDontSee('data-driver-sign-out', false);
        $id = (int) DB::table('drivers')->where('name', 'Pedro Cruz')->value('id');
        $this->signIn($id);
        $this->get(route('driver.trips'))->assertOk()->assertSee('data-driver-sign-out', false)->assertDontSee('Not you? Sign out');
    }

    public function test_two_drivers_with_the_same_short_name_are_told_apart_by_code(): void
    {
        $this->link();
        $this->withPin($this->driver('Pedro Cruz', ['code' => 'TST-D001']));
        $this->withPin($this->driver('Pedro Camacho', ['code' => 'TST-D002']));

        $this->get(route('driver.login', $this->token))->assertSee('Pedro C. (TST-D001)')->assertSee('Pedro C. (TST-D002)');
    }

    public function test_an_unknown_link_or_a_deleted_company_is_not_found(): void
    {
        $this->link();

        $this->get(route('driver.login', str_repeat('z', 40)))->assertNotFound();
        $this->get('/driver-login/short')->assertNotFound();

        DB::table('truckers')->where('id', $this->truckerId)->update(['deleted_at' => now()]);
        $this->get(route('driver.login', $this->token))->assertNotFound();
    }

    public function test_a_company_with_no_pin_yet_says_so(): void
    {
        $this->link();

        $this->get(route('driver.login', $this->token))->assertOk()->assertSee('No driver can sign in yet');
    }

    /* -------- the driver: signing in -------- */

    public function test_a_driver_signs_in_and_sees_their_page(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));

        $this->signIn($id)->assertRedirect(route('driver.trips'));
        // The first page after a correct PIN greets with the green check; a reload does not repeat it.
        $this->get(route('driver.trips'))->assertOk()->assertSee('Hi, Pedro Cruz')->assertSee('data-pin-welcome', false);
        $this->get(route('driver.trips'))->assertOk()->assertDontSee('data-pin-welcome', false);

        $this->assertNotNull(DB::table('driver_pins')->where('driver_id', $id)->value('last_sign_in_at'));
        // Opening the link on a phone that is signed in goes straight to the trips.
        $this->get(route('driver.login', $this->token))->assertRedirect(route('driver.trips'));
    }

    public function test_a_wrong_pin_a_stranger_and_an_unknown_name_all_answer_the_same(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));
        $noPin = $this->driver('Juan Lopez');
        $helper = $this->withPin($this->driver('Helper Cruz', ['role' => 'Crew']));
        $other = $this->withPin($this->driver('Other Driver', ['trucker_id' => $this->company('BBB')]));

        foreach ([[$id, '135790'], [$noPin, '482916'], [$helper, '482916'], [$other, '482916'], [999999, '482916']] as [$driver, $pin]) {
            $this->signIn($driver, $pin)
                ->assertRedirect(route('driver.login', $this->token))
                ->assertSessionHasErrors(['pin' => 'That name and PIN do not match. Try again, or ask your trucker.'])
                ->assertCookieMissing(DriverPass::COOKIE);
        }

        $this->get(route('driver.trips'))->assertUnauthorized();
    }

    public function test_a_refused_pin_page_carries_the_error_effects(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));

        $this->signIn($id, '135790')->assertSessionHasErrors('pin');

        $this->get(route('driver.login', $this->token))->assertOk()
            ->assertSee('pin-dots-error', false)
            ->assertSee('pin-error-pop', false);
    }

    public function test_the_form_asks_for_a_name_and_a_pin_of_numbers(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));

        // The page sends no referrer, so a refusal must not depend on "back": the session's last page here is /offline.
        $this->withSession(['_previous' => ['url' => url('/offline')]])
            ->post(route('driver.sign-in', $this->token), ['pin' => '482916'])
            ->assertRedirect(route('driver.login', $this->token))
            ->assertSessionHasErrors('driver');
        $this->post(route('driver.sign-in', $this->token), ['driver' => $id])->assertSessionHasErrors('pin');
        $this->post(route('driver.sign-in', $this->token), ['driver' => $id, 'pin' => 'abcd'])->assertSessionHasErrors('pin');
        $this->post(route('driver.sign-in', $this->token), ['driver' => $id, 'pin' => '12'])->assertSessionHasErrors('pin');
        // A PIN is exactly six numbers: four or five do not sign in, whatever the driver's PIN is.
        $this->post(route('driver.sign-in', $this->token), ['driver' => $id, 'pin' => '4829'])->assertSessionHasErrors(['pin' => 'Your PIN is 6 numbers.']);
        $this->post(route('driver.sign-in', $this->token), ['driver' => $id, 'pin' => '4829165'])->assertSessionHasErrors('pin');
    }

    public function test_the_pin_is_never_flashed_back(): void
    {
        $this->link();
        $id = $this->driver('Pedro Cruz');

        $this->post(route('driver.sign-in', $this->token), ['driver' => $id, 'pin' => '48'])->assertSessionHas('_old_input.driver')->assertSessionMissing('_old_input.pin');
    }

    public function test_five_wrong_pins_lock_that_driver_until_the_time_passes_or_the_trucker_unlocks(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));
        $other = $this->withPin($this->driver('Juan Lopez'), '739154');

        for ($i = 0; $i < DriverPass::MAX_TRIES; $i++) {
            $this->signIn($id, '135790')->assertSessionHasErrors('pin');
        }

        // The right PIN is refused while it is locked, and says how long.
        $this->signIn($id)->assertSessionHasErrors(['pin' => 'Too many wrong tries. Try again in 15 minutes, or ask your trucker.']);
        $this->get(route('driver.trips'))->assertUnauthorized();
        // One driver's lock is not another's.
        $this->signIn($other, '739154')->assertRedirect(route('driver.trips'));
        $this->signOutPhone();

        $this->actingAs($this->account())->get(route('my-drivers.index'))->assertSee('Locked: too many wrong tries');

        // Time passes.
        DB::table('driver_pins')->where('driver_id', $id)->update(['locked_until' => now()->subMinute()]);
        $this->signIn($id)->assertRedirect(route('driver.trips'));
        $this->signOutPhone();

        // Or the trucker lets them try again.
        DB::table('driver_pins')->where('driver_id', $id)->update(['locked_until' => now()->addMinutes(10)]);
        $this->actingAs($this->account())->post(route('my-drivers.pin.unlock', $id))->assertSessionHasNoErrors();
        $this->signIn($id)->assertRedirect(route('driver.trips'));
    }

    public function test_a_right_pin_starts_the_count_again(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));

        for ($i = 0; $i < DriverPass::MAX_TRIES - 1; $i++) {
            $this->signIn($id, '135790');
        }

        $this->signIn($id)->assertRedirect(route('driver.trips'));
        $this->signOutPhone();
        $this->assertSame(0, (int) DB::table('driver_pins')->where('driver_id', $id)->value('failed_tries'));

        $this->signIn($id, '135790')->assertSessionHasErrors('pin');
        $this->signIn($id)->assertRedirect(route('driver.trips'));
    }

    public function test_the_sign_in_is_limited_per_phone(): void
    {
        $this->link();
        $id = $this->driver('Pedro Cruz');

        for ($i = 0; $i < 20; $i++) {
            $this->post(route('driver.sign-in', $this->token), ['driver' => $id, 'pin' => 'x'])->assertSessionHasErrors('pin');
        }

        $this->post(route('driver.sign-in', $this->token), ['driver' => $id, 'pin' => '482916'])->assertStatus(429);
    }

    /* -------- the phone stays signed in, until someone ends it -------- */

    public function test_a_phone_is_signed_out_when_the_pin_changes_or_the_access_ends(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));

        $this->signIn($id);
        $this->get(route('driver.trips'))->assertOk();

        DriverPass::setPin($id, '739154');
        $this->get(route('driver.trips'))->assertUnauthorized();

        $this->signIn($id, '739154');
        $this->get(route('driver.trips'))->assertOk();

        DriverPass::turnOff($id);
        $this->get(route('driver.trips'))->assertUnauthorized();

        // A PIN given again later does not wake the old phone: the version only goes up.
        $phone = $this->defaultCookies;
        DriverPass::setPin($id, '482916');
        $this->defaultCookies = $phone;
        $this->get(route('driver.trips'))->assertUnauthorized();
        $this->get(route('driver.login', $this->token))->assertOk()->assertSee('Pedro C.');
    }

    public function test_signing_everyone_out_keeps_the_pins(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));
        $theirs = $this->withPin($this->driver('Other Driver', ['trucker_id' => $this->company('BBB')]), '739154');
        $before = DB::table('driver_pins')->where('driver_id', $theirs)->value('session_version');

        $this->signIn($id);
        $this->actingAs($this->account())->post(route('my-drivers.sign-out'))->assertSessionHasNoErrors();

        $this->get(route('driver.trips'))->assertUnauthorized();
        $this->signIn($id)->assertRedirect(route('driver.trips'));
        // Another company is not signed out.
        $this->assertSame($before, DB::table('driver_pins')->where('driver_id', $theirs)->value('session_version'));
    }

    public function test_turning_the_link_off_does_not_sign_anyone_out(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));
        $this->signIn($id);

        $this->actingAs($this->account())->delete(route('my-drivers.link.destroy'));

        $this->get(route('driver.trips'))->assertOk();
        $this->signOutPhone();
        $this->post(route('driver.sign-in', $this->token), ['driver' => $id, 'pin' => '482916'])->assertNotFound();
    }

    public function test_a_removed_driver_a_helper_or_a_deleted_company_is_signed_out(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));
        $this->signIn($id);

        DB::table('drivers')->where('id', $id)->update(['role' => 'Crew']);
        $this->get(route('driver.trips'))->assertUnauthorized();

        DB::table('drivers')->where('id', $id)->update(['role' => 'Driver', 'deleted_at' => now()]);
        $this->get(route('driver.trips'))->assertUnauthorized();

        DB::table('drivers')->where('id', $id)->update(['deleted_at' => null]);
        $this->get(route('driver.trips'))->assertOk();

        DB::table('truckers')->where('id', $this->truckerId)->update(['deleted_at' => now()]);
        $this->get(route('driver.trips'))->assertUnauthorized();
    }

    public function test_a_phone_expires_after_thirty_days(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));
        $version = (int) DB::table('driver_pins')->where('driver_id', $id)->value('session_version');

        $this->withCookie(DriverPass::COOKIE, json_encode(['d' => $id, 'v' => $version, 't' => now()->subDays(29)->timestamp]));
        $this->get(route('driver.trips'))->assertOk();

        $this->withCookie(DriverPass::COOKIE, json_encode(['d' => $id, 'v' => $version, 't' => now()->subDays(31)->timestamp]));
        $this->get(route('driver.trips'))->assertUnauthorized();
    }

    public function test_a_bad_cookie_is_just_signed_out(): void
    {
        foreach (['', 'junk', '[]', json_encode(['d' => 'x', 'v' => 1, 't' => time()]), json_encode(['d' => 1])] as $value) {
            $this->withCookie(DriverPass::COOKIE, $value)->get(route('driver.trips'))->assertUnauthorized();
        }
    }

    public function test_signing_out_clears_the_phone_and_goes_back_to_the_company_page(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));
        $this->signIn($id);

        $this->post(route('driver.sign-out'))->assertRedirect(route('driver.login', $this->token));

        // With no link left, it only says so.
        DB::table('driver_links')->delete();
        $this->post(route('driver.sign-out'))->assertOk()->assertSee('You are signed out');
    }

    /* -------- the driver: their trips -------- */

    public function test_without_signing_in_there_is_nothing_to_see(): void
    {
        $id = $this->withPin($this->driver('Pedro Cruz'));
        $this->booked(['driver_id' => $id]);

        $this->get(route('driver.trips'))
            ->assertUnauthorized()
            ->assertSee('You are not signed in')
            ->assertDontSee('ABC 1234');
    }

    public function test_a_driver_sees_only_their_own_trips_that_are_theirs_to_drive(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));
        $other = $this->driver('Juan Lopez');

        $mine = $this->booked(['driver_id' => $id]);
        $this->stop($mine, '100');
        $this->stop($mine, '200');
        $this->booked(['driver_id' => $other, 'truck_id' => $this->secondTruck('OTHER 111')]);
        $this->booked(['driver_id' => $id, 'status' => 'pending', 'truck_id' => $this->secondTruck('PENDING 22')]);
        $this->booked(['driver_id' => $id, 'status' => 'declined', 'truck_id' => $this->secondTruck('DECLINED 33')]);
        $this->booked(['driver_id' => $id, 'status' => 'cancelled', 'truck_id' => $this->secondTruck('CANCEL 44'), 'delivery_date' => today()->addDay()->toDateString()]);
        $this->booked(['driver_id' => $id, 'status' => 'dispatched', 'truck_id' => $this->secondTruck('OUT 55'), 'delivery_date' => today()->subDays(3)->toDateString()]);
        $this->booked(['driver_id' => $id, 'status' => 'closed', 'truck_id' => $this->secondTruck('DONE 66'), 'delivery_date' => today()->subDays(5)->toDateString()]);
        $this->booked(['driver_id' => $id, 'status' => 'closed', 'truck_id' => $this->secondTruck('OLD 77'), 'delivery_date' => today()->subDays(40)->toDateString()]);
        $this->booked(['driver_id' => $id, 'status' => 'confirmed', 'truck_id' => $this->secondTruck('MISSED 88'), 'delivery_date' => today()->subDays(2)->toDateString()]);

        $this->signOutPhone();
        $this->signIn($id);

        $page = $this->get(route('driver.trips'))->assertOk();

        $page->assertSee('ABC 1234')->assertSee('Taguig Store')->assertSee('Tagaytay Store')->assertSee('Open in Maps')
            ->assertSee('Today')
            ->assertSee('CANCEL 44')->assertSee('This trip was cancelled. Do not go.')
            ->assertSee('OUT 55')->assertSee('On the road')
            ->assertSee('DONE 66')->assertSee('Completed lately')
            ->assertDontSee('OTHER 111')->assertDontSee('PENDING 22')->assertDontSee('DECLINED 33')
            ->assertDontSee('OLD 77')->assertDontSee('MISSED 88');
    }

    public function test_a_driver_sees_a_map_of_the_stores_of_a_trip_still_to_drive_and_never_the_depot(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));
        DB::table('stores')->where('code', '100')->update(['latitude' => 14.5176, 'longitude' => 121.0509, 'geo_source' => 'address']);
        DB::table('depots')->where('id', $this->depotId)->update(['latitude' => 14.2812, 'longitude' => 121.1111]);
        $mine = $this->booked(['driver_id' => $id, 'rate' => 3850]);
        $this->stop($mine, '100');
        $done = $this->booked(['driver_id' => $id, 'status' => 'closed', 'truck_id' => $this->secondTruck('DONE 66'), 'delivery_date' => today()->subDay()->toDateString()]);
        $this->stop($done, '100');

        $this->signOutPhone();
        $this->signIn($id);
        $page = $this->get(route('driver.trips'))->assertOk();

        // One map (the closed trip has none), with the store's pin and a map module to draw it.
        $this->assertSame(1, substr_count($page->getContent(), 'data-trip-map'));
        $page->assertSee('14.5176', false)->assertSee('Map of the stores of this trip')
            ->assertDontSee('14.2812', false)->assertDontSee('121.1111', false)
            ->assertDontSee('Place them in Master Data')->assertDontSee('3850');

        // The same road route setting as the other maps: the driver's browser is told the router address, nothing else.
        $page->assertSee('data-router="' . config('maps.router') . '"', false);
        \App\Models\Setting::set(\App\Models\Setting::MAPS_ROUTING, '0');
        $this->get(route('driver.trips'))->assertOk()->assertDontSee('data-router=', false);
    }

    public function test_the_drivers_map_is_off_when_maps_are_off_and_has_a_limit(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));
        DB::table('stores')->where('code', '100')->update(['latitude' => 14.5176, 'longitude' => 121.0509]);

        foreach (['A 1', 'B 2', 'C 3', 'D 4', 'E 5'] as $plate) {
            $this->stop($this->booked(['driver_id' => $id, 'truck_id' => $this->secondTruck($plate)]), '100');
        }

        $this->signOutPhone();
        $this->signIn($id);

        // A phone only has so many canvases: the first three trips get one.
        $this->assertSame(3, substr_count($this->get(route('driver.trips'))->getContent(), 'data-trip-map '));

        \App\Models\Setting::set(\App\Models\Setting::MAPS_ENABLED, '0');
        $this->get(route('driver.trips'))->assertOk()->assertDontSee('data-trip-map', false)->assertSee('Open in Maps');
    }

    public function test_the_page_never_shows_money_or_notes_and_the_map_link_is_for_the_store(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));
        $trip = $this->booked(['driver_id' => $id, 'rate' => 3850, 'driver_pay' => 1234.56, 'crew_pay' => 765.43, 'helper' => 'Secret Helper', 'reason' => 'Secret reason']);
        DB::table('trip_stops')->insert([
            'trip_id' => $trip, 'store_id' => DB::table('stores')->where('code', '100')->value('id'), 'depot_id' => $this->depotId,
            'delivery_date' => today()->toDateString(), 'remarks' => 'Secret remark', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('stores')->where('code', '100')->update(['address' => '12 Test Street']);

        $this->signIn($id);
        $page = $this->get(route('driver.trips'))->assertOk();

        foreach (['3850', '3,850', '1234.56', '1,234', '765.43', 'Secret Helper', 'Secret reason', 'Secret remark', '₱'] as $secret) {
            $page->assertDontSee($secret);
        }

        $page->assertSee('12 Test Street')
            ->assertSee('https://www.google.com/maps/search/?api=1&amp;query=' . rawurlencode('Taguig Store, 12 Test Street, Taguig, Metro Manila'), false)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_the_trips_of_a_phone_cost_a_fixed_number_of_queries(): void
    {
        $this->link();
        $id = $this->withPin($this->driver('Pedro Cruz'));
        $this->signIn($id);

        foreach (range(1, 6) as $n) {
            $trip = $this->booked(['driver_id' => $id, 'truck_id' => $this->secondTruck('BULK ' . $n)]);
            $this->stop($trip, '100');
            $this->stop($trip, '200');
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('driver.trips'))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        // The phone's cookie, the trips, their stops: not a query per trip.
        $this->assertLessThanOrEqual(8, $count);
    }

    public function test_the_trucker_actions_are_in_the_audit_trail_without_the_pin(): void
    {
        $id = $this->driver('Pedro Cruz');
        $this->actingAs($this->account());

        $this->post(route('my-drivers.link.store'));
        $this->put(route('my-drivers.pin.update', $id), ['pin' => '739154']);
        $this->delete(route('my-drivers.pin.destroy', $id));

        $log = json_encode(DB::table('audit_logs')->get());
        $this->assertStringContainsString('Set the PIN of a driver', $log);
        $this->assertStringContainsString('Made the driver login link of their company', $log);
        $this->assertStringContainsString('Turned off the sign in of a driver', $log);
        $this->assertStringNotContainsString('739154', $log);
        $this->assertStringNotContainsString(DB::table('driver_links')->value('token'), $log);
    }

    public function test_the_trucker_role_already_has_the_permission(): void
    {
        $this->assertContains('manage drivers', Role::BUSINESS_ROLES[Role::TRUCKER]);
    }

    // A second truck, so two trips on one day do not share a plate.
    private function secondTruck(string $plate): int
    {
        return (int) DB::table('trucks')->insertGetId(['plate_number' => $plate, 'trucker_id' => $this->truckerId, 'truck_type_id' => $this->truckTypeId('L300')]);
    }
}
