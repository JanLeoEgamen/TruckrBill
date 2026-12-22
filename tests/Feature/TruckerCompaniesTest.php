<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TruckerUser;
use App\Models\User;
use Database\Seeders\BusinessRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// One account can sign in for several trucking companies; `users.trucker_id` is the one it works in right now.
class TruckerCompaniesTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    private int $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
        $this->seed(BusinessRoleSeeder::class);
        $this->other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Co', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function truckerAccount(): User
    {
        $person = User::factory()->create();
        $person->assignRole(Role::TRUCKER);

        return $person;
    }

    public function test_an_account_can_be_linked_to_several_companies_and_stays_on_the_first(): void
    {
        $person = $this->truckerAccount();

        $this->actingAs($this->superAdmin())
            ->post(route('truckers.accounts.store', $this->truckerId), ['user_id' => $person->id])->assertSessionHasNoErrors();
        $this->post(route('truckers.accounts.store', $this->other), ['user_id' => $person->id])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$this->truckerId, $this->other], DB::table('trucker_user')->where('user_id', $person->id)->pluck('trucker_id')->all());
        // Linking a second company does not move the one it is working in.
        $this->assertEquals($this->truckerId, DB::table('users')->where('id', $person->id)->value('trucker_id'));

        // Both Accounts pages list it; once linked it is no longer offered there.
        $this->get(route('truckers.accounts', $this->other))->assertOk()->assertSee($person->email);
        $this->get(route('truckers.accounts', $this->truckerId))->assertOk()->assertSee($person->email);
    }

    public function test_unlinking_the_active_company_moves_the_account_to_its_other_one(): void
    {
        $person = $this->truckerAccount();
        TruckerUser::link($person->id, $this->truckerId);
        TruckerUser::link($person->id, $this->other);

        $this->actingAs($this->superAdmin())
            ->delete(route('truckers.accounts.destroy', [$this->truckerId, $person->id]))->assertSessionHasNoErrors();

        $this->assertEquals($this->other, DB::table('users')->where('id', $person->id)->value('trucker_id'));
        $this->assertSame(1, DB::table('trucker_user')->where('user_id', $person->id)->count());

        $this->delete(route('truckers.accounts.destroy', [$this->other, $person->id]));
        $this->assertNull(DB::table('users')->where('id', $person->id)->value('trucker_id'));
    }

    public function test_the_account_menu_switches_between_its_own_companies_only(): void
    {
        $person = $this->truckerAccount();
        TruckerUser::link($person->id, $this->truckerId);
        TruckerUser::link($person->id, $this->other);

        $third = (int) DB::table('truckers')->insertGetId(['code' => 'THI', 'company_name' => 'Third Co', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($person->refresh())->get(route('dashboard'))->assertOk()->assertSee('Working for')->assertSee('Other Co');

        $this->post(route('company.switch'), ['trucker_id' => $this->other])->assertRedirect(route('dashboard'))->assertSessionHas('success');
        $this->assertEquals($this->other, DB::table('users')->where('id', $person->id)->value('trucker_id'));

        // Not one of its companies: refused, nothing changes.
        $this->post(route('company.switch'), ['trucker_id' => $third])->assertSessionHasErrors('trucker_id');
        $this->assertEquals($this->other, DB::table('users')->where('id', $person->id)->value('trucker_id'));

        // Staff with no company have nothing to switch to.
        $this->actingAs($this->superAdmin())->post(route('company.switch'), ['trucker_id' => $this->other])->assertSessionHasErrors('trucker_id');
    }

    // Whoever signs in for the company is told about it, even with another company active right now.
    public function test_every_account_of_a_company_is_a_recipient_whatever_its_active_company(): void
    {
        $person = $this->truckerAccount();
        TruckerUser::link($person->id, $this->truckerId);
        TruckerUser::link($person->id, $this->other);
        TruckerUser::switch($person->id, $this->other);

        $this->assertContains($person->id, TruckerUser::ids($this->truckerId)->map(fn ($id) => (int) $id)->all());
        $this->assertContains($person->id, TruckerUser::ids($this->other)->map(fn ($id) => (int) $id)->all());
    }

    public function test_an_invited_person_gets_the_company_in_their_list(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        $response = $this->actingAs($this->superAdmin())
            ->postJson(route('truckers.accounts.invite-link', $this->truckerId), ['email' => 'new@truck.test'])->assertOk();
        parse_str(parse_url($response->json('link'), PHP_URL_QUERY), $query);
        auth()->logout();

        $this->post(route('register'), [
            'invite_token' => $query['invite'], 'first_name' => 'New', 'last_name' => 'Person',
            'email' => 'new@truck.test', 'password' => 'Passw0rd!', 'password_confirmation' => 'Passw0rd!',
        ])->assertSessionHasNoErrors();

        $person = User::where('email', 'new@truck.test')->firstOrFail();
        $this->assertEquals($this->truckerId, $person->trucker_id);
        $this->assertSame(1, DB::table('trucker_user')->where('user_id', $person->id)->where('trucker_id', $this->truckerId)->count());
    }

    // Combined mode: the setting, not the account, decides whether the lists mix the companies.
    public function test_combined_mode_shows_every_company_of_the_account_and_never_another(): void
    {
        $account = $this->userWith('confirm trips');
        TruckerUser::link($account->id, $this->truckerId);
        TruckerUser::link($account->id, $this->other);
        $account->refresh();
        $third = (int) DB::table('truckers')->insertGetId(['code' => 'THI', 'company_name' => 'Third Co', 'created_at' => now(), 'updated_at' => now()]);

        $mine = $this->trip();
        $otherTrip = $this->trip(['trucker_id' => $this->other]);
        $strangers = $this->trip(['trucker_id' => $third]);

        // One at a time (the default): only the company in use.
        $this->assertSame('switch', \App\Models\Setting::companyMode());
        $this->actingAs($account);
        $this->get(route('trips.show', $mine))->assertOk();
        $this->get(route('trips.show', $otherTrip))->assertNotFound();
        $this->assertSame(1, array_sum(\App\Models\Trip::countsByStatus(\App\Support\CompanyScope::for($account, 'view trips'), [])));

        // Combined: both of its companies, still not a third.
        \App\Models\Setting::set(\App\Models\Setting::COMPANY_MODE, 'combined');
        $this->get(route('trips.show', $mine))->assertOk();
        $this->get(route('trips.show', $otherTrip))->assertOk();
        $this->get(route('trips.show', $strangers))->assertNotFound();
        $this->assertSame(2, array_sum(\App\Models\Trip::countsByStatus(\App\Support\CompanyScope::for($account, 'view trips'), [])));

        // The menu says so; the switch stays, for the drivers and crew of one company.
        $this->get(route('dashboard'))->assertOk()->assertSee('All your companies (2)')->assertSee('Drivers and crew for');
    }

    public function test_staff_keep_seeing_every_company_whatever_the_mode(): void
    {
        \App\Models\Setting::set(\App\Models\Setting::COMPANY_MODE, 'combined');
        $staff = $this->userWith('view trips');

        $this->assertNull(\App\Support\CompanyScope::for($staff, 'view trips'));
    }

    public function test_an_account_with_no_company_sees_nothing_in_either_mode(): void
    {
        $account = $this->userWith('confirm trips');
        $this->trip();

        foreach (['switch', 'combined'] as $mode) {
            \App\Models\Setting::set(\App\Models\Setting::COMPANY_MODE, $mode);

            $this->assertSame(0, array_sum(\App\Models\Trip::countsByStatus(\App\Support\CompanyScope::for($account, 'view trips'), [])));
        }
    }

    public function test_the_company_mode_is_saved_from_system_configuration_and_refuses_other_values(): void
    {
        $this->actingAs($this->superAdmin())->get(route('settings.index'))->assertOk()
            ->assertSee('An account with several companies sees')->assertSee('name="company_mode"', false);
        $this->assertSame('switch', \App\Models\Setting::companyMode());

        $this->putJson(route('settings.update'), ['app_name' => 'TruckrBill', 'company_mode' => 'combined'])->assertOk();
        $this->assertSame('combined', \App\Models\Setting::companyMode());

        $this->putJson(route('settings.update'), ['app_name' => 'TruckrBill', 'company_mode' => 'everything'])
            ->assertUnprocessable()->assertJsonValidationErrors(['company_mode']);
        $this->assertSame('combined', \App\Models\Setting::companyMode());

        // A caller that leaves it out changes nothing; someone who may only view cannot change it.
        $this->putJson(route('settings.update'), ['app_name' => 'TruckrBill'])->assertOk();
        $this->assertSame('combined', \App\Models\Setting::companyMode());

        $this->actingAs($this->userWith('view settings'))->putJson(route('settings.update'), ['app_name' => 'TruckrBill', 'company_mode' => 'switch'])->assertForbidden();
        $this->assertSame('combined', \App\Models\Setting::companyMode());
    }
}
