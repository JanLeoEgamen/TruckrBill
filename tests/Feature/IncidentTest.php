<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Masterlist;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\BosExport;
use Database\Seeders\BusinessRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

class IncidentTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 15:00:00');
        $this->makeTruckingData();
        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);
        Storage::fake('local');

        // No wait to contest: most tests are about the money. The window has its own tests below.
        Setting::set(Setting::INCIDENT_CONTEST_DAYS, '0');
    }

    public function test_a_charge_from_an_incident_waits_for_the_bill_and_stays_with_the_trip(): void
    {
        $logistics = $this->account('Logistics');
        $trip = $this->trip(['status' => 'closed', 'rate' => 1000, 'delivery_date' => '2026-12-04']);
        $this->actingAs($logistics)->post(route('trips.incidents.store', $trip), $this->report());
        $id = (int) DB::table('incidents')->value('id');

        $this->post(route('incidents.charges.store', $id), $this->charge('Towing', 'add', 500))->assertSessionHasNoErrors();
        $this->post(route('incidents.charges.store', $id), $this->charge('Huge penalty', 'deduct', 90000))->assertSessionHasNoErrors();
        $this->get(route('incidents.show', $id))->assertOk()->assertSee('Towing')->assertSee('Not on any bill until someone else approves it.');
        $this->approve($id);
        $this->get(route('incidents.show', $id))->assertSee('Approved. Waiting for the trip to be billed.');

        // The deduction is more than the bill: it stays off, and the run still makes the bill.
        $billId = Bill::generate(null, Carbon::parse('2026-12-04'))['bills'][0]['id'];
        $total = (float) DB::table('bills')->value('total');
        $this->assertEquals(500, DB::table('bills')->value('charges_amount'));
        $this->assertDatabaseHas('bill_charges', ['description' => 'Huge penalty', 'bill_id' => null]);
        $this->get(route('bills.show', $billId))->assertOk()->assertSee('Towing')->assertSee('Incident: Truck breakdown');
        $this->get(route('incidents.show', $id))->assertSee(DB::table('bills')->value('number'))->assertSee('goes on the bill within the hour');

        // A disapproved bill keeps its copy; the next bill gets the charge too.
        $this->post(route('bills.disapprove', $billId), ['reason' => 'Wrong'])->assertSessionHasErrors('bill');
        DB::table('bills')->update(['status' => 'for_logistics']);
        $this->post(route('bills.disapprove', $billId), ['reason' => 'Wrong'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bill_charges', ['description' => 'Towing', 'bill_id' => $billId]);
        $this->assertDatabaseHas('bill_charges', ['description' => 'Towing', 'bill_id' => null]);

        $next = Bill::generate(null, Carbon::parse('2026-12-04'))['bills'][0]['id'];
        $this->assertEquals($total, DB::table('bills')->where('id', $next)->value('total'));

        // A trip taken off a returned bill takes its charge along.
        DB::table('bills')->where('id', $next)->update(['status' => 'returned']);
        $this->delete(route('bills.trips.destroy', [$next, $trip]))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('bill_charges', ['bill_id' => $next]);
        $this->assertEquals(0, DB::table('bills')->where('id', $next)->value('total'));
    }

    public function test_a_charge_on_a_billed_trip_goes_straight_to_the_bill(): void
    {
        $logistics = $this->account('Logistics');
        $trip = $this->trip(['status' => 'closed', 'rate' => 1000, 'delivery_date' => '2026-12-04']);
        $this->actingAs($logistics)->post(route('trips.incidents.store', $trip), $this->report());
        $id = (int) DB::table('incidents')->value('id');
        Bill::generate(null, Carbon::parse('2026-12-04'));
        $total = (float) DB::table('bills')->value('total');

        $this->post(route('incidents.charges.store', $id), $this->charge('Damaged goods', 'deduct', 200))->assertSessionHasNoErrors();
        $this->assertEquals($total, DB::table('bills')->value('total'), 'Only a proposal: nothing on the bill yet.');
        $this->approve($id);
        $this->assertEquals($total - 200, DB::table('bills')->value('total'));

        // A deduction bigger than the bill is approved but stays off the bill.
        $this->post(route('incidents.charges.store', $id), $this->charge('Too much', 'deduct', 90000))->assertSessionHasNoErrors();
        $this->approve($id);
        $this->assertEquals($total - 200, DB::table('bills')->value('total'));
        $this->assertDatabaseHas('bill_charges', ['description' => 'Too much', 'bill_id' => null, 'approval' => 'approved']);
        DB::table('bill_charges')->where('description', 'Too much')->delete();

        DB::table('bills')->update(['status' => 'for_process']);
        $this->assertSame(DB::table('bills')->value('number') . ' Damaged goods (Incident: Truck breakdown)', BosExport::rows()[2][19]);

        $charge = (int) DB::table('bill_charges')->value('id');
        $this->delete(route('incidents.charges.destroy', [$id, $charge]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bill_charges', 0);
        $this->assertEquals($total, DB::table('bills')->value('total'));
    }

    public function test_only_adjust_bills_adds_a_charge_and_the_depot_sees_none(): void
    {
        $trip = $this->trip(['status' => 'closed']);
        $this->actingAs($this->account('Logistics'))->post(route('trips.incidents.store', $trip), $this->report());
        $id = (int) DB::table('incidents')->value('id');
        $this->post(route('incidents.charges.store', $id), $this->charge('Towing', 'add', 500));
        $this->approve($id);
        $charge = (int) DB::table('bill_charges')->value('id');

        foreach (['Depot', Role::TRUCKER] as $role) {
            $this->actingAs($this->account($role, $role === Role::TRUCKER ? $this->truckerId : null));
            $this->post(route('incidents.charges.store', $id), $this->charge('Mine', 'add', 1))->assertForbidden();
            $this->delete(route('incidents.charges.destroy', [$id, $charge]))->assertForbidden();
            $page = $this->get(route('incidents.show', $id))->assertOk()->assertDontSee(route('incidents.charges.store', $id));
            $role === 'Depot' ? $page->assertDontSee('Towing') : $page->assertSee('Towing');
        }

        // Given to another company meanwhile: no bill can take a new charge of this report.
        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking', 'bos_code' => '3000002']);
        DB::table('trips')->where('id', $trip)->update(['trucker_id' => $other]);
        $this->actingAs($this->account('Logistics'))->post(route('incidents.charges.store', $id), $this->charge('Late', 'add', 1))->assertSessionHasErrors('incident');
        $this->assertDatabaseCount('bill_charges', 1);
    }

    public function test_the_gl_account_of_a_report_is_kept_and_starts_the_charge(): void
    {
        $trip = $this->trip(['status' => 'closed']);
        $account = $this->glAccount('Towing');

        // The depot does not handle bills: no field, and what it posts anyway is not taken.
        $this->actingAs($this->account('Depot'))->get(route('trips.show', $trip))->assertOk()->assertDontSee('GL account (optional)');
        $this->post(route('trips.incidents.store', $trip), $this->report(['gl_account_id' => $account]))->assertSessionHasNoErrors();
        $this->assertNull(DB::table('incidents')->value('gl_account_id'));

        $this->actingAs($this->account('Logistics'))->get(route('trips.show', $trip))->assertOk()->assertSee('GL account (optional)')->assertSee('Towing');
        $this->post(route('trips.incidents.store', $trip), $this->report(['gl_account_id' => 999999]))->assertSessionHasErrors('gl_account_id');
        $this->post(route('trips.incidents.store', $trip), $this->report(['gl_account_id' => $account]))->assertSessionHasNoErrors();

        $id = (int) DB::table('incidents')->max('id');
        $this->assertDatabaseHas('incidents', ['id' => $id, 'gl_account_id' => $account]);
        $this->get(route('incidents.show', $id))->assertOk()->assertSee('<option value="' . $account . '" selected', false);
        $this->assertSame('incidents using it', Masterlist::usedBy('gl-accounts', $account));
    }

    // Someone other than whoever is acting approves the charges proposed on an incident; then the acting person is back.
    private function approve(int $incident, string $role = 'Manager'): void
    {
        $previous = auth()->user();

        $this->actingAs($this->account($role))->post(route('incidents.charges.approve', $incident))->assertSessionHasNoErrors();
        $this->actingAs($previous);
    }

    private function charge(string $description, string $kind, float $amount): array
    {
        return ['gl_account_id' => $this->glAccount($description), 'kind' => $kind, 'amount' => $amount];
    }

    public function test_a_trucker_reports_an_incident_with_photos_and_logistics_is_told(): void
    {
        $logistics = $this->account('Logistics');
        $trip = $this->trip(['status' => 'dispatched']);

        $this->actingAs($this->account(Role::TRUCKER, $this->truckerId))
            ->post(route('trips.incidents.store', $trip), $this->report(['photos' => [UploadedFile::fake()->image('flat.jpg')]]))
            ->assertSessionHasNoErrors();

        $incident = DB::table('incidents')->first();
        $this->assertSame([$trip, $this->truckId, $this->truckerId, 'breakdown', 'open'], [
            (int) $incident->trip_id, (int) $incident->truck_id, (int) $incident->trucker_id, $incident->type, $incident->status,
        ]);
        Storage::disk('local')->assertExists(json_decode($incident->photos, true)[0]);
        $this->assertSame(['incident_reported'], DB::table('user_notifications')->where('user_id', $logistics->id)->pluck('type')->all());

        $this->get(route('incidents.show', $incident->id))->assertOk()->assertSee('Flat tire')->assertDontSee('Mark as resolved');
        $this->get(route('incidents.photo', [$incident->id, 0]))->assertOk();
        $this->get(route('incidents.photo', [$incident->id, 1]))->assertNotFound();
        $this->get(route('trips.show', $trip))->assertOk()->assertSee('Truck breakdown');
        $this->get(route('incidents.index'))->assertOk()->assertSee('Flat tire');
    }

    public function test_the_company_is_told_when_staff_report_and_when_it_is_resolved(): void
    {
        $trucker = $this->account(Role::TRUCKER, $this->truckerId);
        $logistics = $this->account('Logistics');
        $trip = $this->trip(['status' => 'closed']);

        $this->actingAs($this->account('Depot'))->post(route('trips.incidents.store', $trip), $this->report())->assertSessionHasNoErrors();
        $id = (int) DB::table('incidents')->value('id');

        $this->actingAs($logistics)->get(route('dashboard'))->assertOk()->assertSee('Incidents');
        $this->post(route('incidents.resolve', $id))->assertSessionHasErrors('resolution');
        $this->post(route('incidents.resolve', $id), ['resolution' => 'Tire replaced'])->assertSessionHasNoErrors();
        $this->post(route('incidents.resolve', $id), ['resolution' => 'Again'])->assertSessionHasErrors('incident');

        $this->assertSame('Tire replaced', DB::table('incidents')->value('resolution'));
        $this->assertSame(['incident_reported', 'incident_resolved'],
            DB::table('user_notifications')->where('user_id', $trucker->id)->orderBy('id')->pluck('type')->all());

        $this->post(route('incidents.reopen', $id))->assertSessionHasNoErrors();
        $this->assertSame(['open', null], [DB::table('incidents')->value('status'), DB::table('incidents')->value('resolution')]);
    }

    public function test_a_trucker_never_reaches_another_companys_incident(): void
    {
        $trip = $this->trip(['status' => 'confirmed']);
        $this->actingAs($this->account(Role::TRUCKER, $this->truckerId))
            ->post(route('trips.incidents.store', $trip), $this->report(['photos' => [UploadedFile::fake()->image('a.jpg')]]));
        $id = (int) DB::table('incidents')->value('id');

        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking', 'bos_code' => '3000002']);
        $this->actingAs($this->account(Role::TRUCKER, $other));

        $this->get(route('incidents.index'))->assertOk()->assertDontSee('Flat tire');
        $this->get(route('incidents.show', $id))->assertNotFound();
        $this->get(route('incidents.photo', [$id, 0]))->assertNotFound();
        $this->post(route('trips.incidents.store', $trip), $this->report())->assertNotFound();

        // The trip moves to them: the old company's report does not come with it.
        DB::table('trips')->where('id', $trip)->update(['trucker_id' => $other]);
        $this->get(route('trips.show', $trip))->assertOk()->assertDontSee('Incidents (1)')->assertSee('Incidents (0)');
        $this->get(route('incidents.show', $id))->assertNotFound();
    }

    public function test_a_bad_report_saves_nothing_and_keeps_no_file(): void
    {
        $depot = $this->account('Depot');
        $this->actingAs($depot);

        $this->post(route('trips.incidents.store', $this->trip(['status' => 'pending'])), $this->report(['photos' => [UploadedFile::fake()->image('a.jpg')]]))
            ->assertSessionHasErrors('incident');

        $trip = $this->trip(['status' => 'dispatched']);
        $store = (int) DB::table('stores')->value('id');

        $this->post(route('trips.incidents.store', $trip), $this->report(['store_id' => $store]))->assertSessionHasErrors('incident');
        $this->post(route('trips.incidents.store', $trip), $this->report(['happened_at' => '2026-12-05T08:00']))->assertSessionHasErrors('happened_at');
        $this->post(route('trips.incidents.store', $trip), $this->report(['type' => 'fire']))->assertSessionHasErrors('type');
        $this->post(route('trips.incidents.store', $trip), $this->report(['photos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]]))
            ->assertSessionHasErrors('photos.0');

        $this->assertSame(0, DB::table('incidents')->count());
        $this->assertSame([], Storage::disk('local')->allFiles('incidents'));
    }

    public function test_every_action_needs_its_permission(): void
    {
        $trip = $this->trip(['status' => 'dispatched']);
        $this->actingAs($this->account('Depot'))->post(route('trips.incidents.store', $trip), $this->report());
        $id = (int) DB::table('incidents')->value('id');

        $this->actingAs($this->userWith('view trips'));
        $this->get(route('incidents.index'))->assertForbidden();
        $this->get(route('incidents.show', $id))->assertForbidden();
        $this->get(route('incidents.photo', [$id, 0]))->assertForbidden();
        $this->post(route('trips.incidents.store', $trip), $this->report())->assertForbidden();

        $this->actingAs($this->userWith('view incidents', 'report incidents'));
        $this->post(route('incidents.resolve', $id), ['resolution' => 'x'])->assertForbidden();
        $this->post(route('incidents.reopen', $id))->assertForbidden();
    }

    public function test_an_existing_database_gets_the_permissions_on_the_matching_roles(): void
    {
        $names = ['view incidents', 'report incidents', 'resolve incidents'];
        DB::table('permissions')->whereIn('name', $names)->delete();

        (require database_path('migrations/2026_12_14_000005_add_incident_permissions.php'))->up();

        $held = fn (string $role) => DB::table('roles')->where('roles.name', $role)
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->whereIn('permissions.name', $names)->pluck('permissions.name')->sort()->values()->all();

        $this->assertSame(['report incidents'], $held(Role::TRUCKER));
        $this->assertSame(['report incidents', 'view incidents'], $held('Depot'));
        $this->assertSame(['report incidents', 'resolve incidents', 'view incidents'], $held('Logistics'));
        $this->assertSame(['view incidents'], $held('Manager'));
    }

    private function account(string $role, ?int $truckerId = null): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['trucker_id' => $truckerId]);
        $user->assignRole($role);

        return $user->fresh();
    }

    private function report(array $attributes = []): array
    {
        return $attributes + ['type' => 'breakdown', 'happened_at' => '2026-12-04T13:30', 'description' => 'Flat tire'];
    }
}
