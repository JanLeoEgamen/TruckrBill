<?php

namespace Tests\Feature;

use App\Console\Commands\ApplyIncidentCharges;
use App\Models\Bill;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\ActionStickers;
use Database\Seeders\BusinessRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ReflectionMethod;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// The charges of an incident report: proposed by one person, approved by another, open to the company's contest.
class IncidentApprovalTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    private int $incident;

    private User $logistics;

    private User $manager;

    private User $trucker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 15:00:00');
        $this->makeTruckingData();
        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);
        Storage::fake('local');

        $this->logistics = $this->account('Logistics');
        $this->manager = $this->account('Manager');
        $this->trucker = $this->account(Role::TRUCKER, $this->truckerId);
    }

    public function test_a_proposed_charge_is_on_no_bill_and_the_company_does_not_see_it(): void
    {
        $this->reportAndPropose();
        $charge = DB::table('bill_charges')->first();

        $this->assertSame(['proposed', null], [$charge->approval, $charge->bill_id]);
        $this->assertSame(['incident_charges_proposed'], DB::table('user_notifications')->where('user_id', $this->manager->id)->pluck('type')->all());
        $this->assertSame([], DB::table('user_notifications')->where('user_id', $this->logistics->id)->pluck('type')->all(), 'Who proposed it is not told.');

        // The run does not take it.
        Bill::generate(null, Carbon::parse('2026-12-04'));
        $this->assertEquals(0, DB::table('bills')->value('charges_amount'));
        $this->assertNull(DB::table('bill_charges')->value('bill_id'));

        $this->actingAs($this->trucker)->get(route('incidents.show', $this->incident))->assertOk()->assertDontSee('Towing');
        $this->actingAs($this->logistics)->get(route('incidents.show', $this->incident))->assertOk()
            ->assertSee('Towing')->assertSee('Waiting for approval.')->assertDontSee(route('incidents.charges.approve', $this->incident));
        $this->actingAs($this->manager)->get(route('incidents.show', $this->incident))->assertOk()
            ->assertSee(route('incidents.charges.approve', $this->incident))->assertSee('Your approval is needed.');
    }

    public function test_the_one_who_proposed_cannot_approve_and_someone_else_can_once(): void
    {
        $this->reportAndPropose();

        // Logistics holds the permission, but not for its own proposal.
        $this->actingAs($this->logistics)->post(route('incidents.charges.approve', $this->incident))->assertSessionHasErrors('incident');
        $this->actingAs($this->logistics)->post(route('incidents.charges.reject', $this->incident), ['reason' => 'No'])->assertSessionHasErrors('incident');
        $this->assertSame('proposed', DB::table('bill_charges')->value('approval'));

        $this->actingAs($this->manager)->post(route('incidents.charges.approve', $this->incident))->assertSessionHasNoErrors();
        $charge = DB::table('bill_charges')->first();
        $this->assertSame(['approved', $this->manager->id], [$charge->approval, (int) $charge->approved_by]);
        $this->assertSame('2026-12-09 15:00:00', $charge->apply_after, 'Five days to contest.');
        $this->assertNull($charge->bill_id);

        $this->post(route('incidents.charges.approve', $this->incident))->assertSessionHasErrors('incident');

        // The company is told, with the date; so is whoever proposed it. The approver is not.
        $company = DB::table('user_notifications')->where('user_id', $this->trucker->id)->where('type', 'incident_charges_approved')->first();
        $this->assertStringContainsString('contest them until Dec 9', $company->body);
        $this->assertSame(['incident_charges_decided'], DB::table('user_notifications')->where('user_id', $this->logistics->id)->pluck('type')->all());
        $this->assertNotContains('incident_charges_approved', DB::table('user_notifications')->where('user_id', $this->manager->id)->pluck('type')->all());

        $this->actingAs($this->trucker)->get(route('incidents.show', $this->incident))->assertOk()
            ->assertSee('Towing')->assertSee(route('incidents.contest', $this->incident))->assertSee('Dec 9, 2026, 3:00 PM');
    }

    public function test_turned_down_charges_never_reach_a_bill_and_the_reason_is_kept(): void
    {
        $this->reportAndPropose();

        $this->actingAs($this->manager)->post(route('incidents.charges.reject', $this->incident))->assertSessionHasErrors('reason');
        $this->post(route('incidents.charges.reject', $this->incident), ['reason' => 'The truck was not at fault'])->assertSessionHasNoErrors();

        $charge = DB::table('bill_charges')->first();
        $this->assertSame(['rejected', 'The truck was not at fault'], [$charge->approval, $charge->reject_reason]);
        $this->assertContains('incident_charges_decided', DB::table('user_notifications')->where('user_id', $this->logistics->id)->pluck('type')->all());

        $this->travel(10)->days();
        Bill::generate(null, Carbon::parse('2026-12-14'));
        $this->artisan('incidents:apply-charges')->assertSuccessful();
        $this->assertNull(DB::table('bill_charges')->value('bill_id'));
        $this->assertEquals(0, DB::table('bills')->value('charges_amount'));

        $this->actingAs($this->logistics)->get(route('incidents.show', $this->incident))->assertSee('Turned down: The truck was not at fault');
        $this->actingAs($this->trucker)->get(route('incidents.show', $this->incident))->assertDontSee('Towing');
    }

    public function test_an_approved_charge_waits_out_the_window_then_goes_on_the_bill_of_its_trip(): void
    {
        $this->reportAndPropose();
        $this->actingAs($this->manager)->post(route('incidents.charges.approve', $this->incident));

        // The trip is billed inside the window: the bill does not take the charge.
        Bill::generate(null, Carbon::parse('2026-12-04'));
        $total = (float) DB::table('bills')->value('total');
        $this->assertNull(DB::table('bill_charges')->value('bill_id'));

        $this->artisan('incidents:apply-charges')->assertSuccessful();
        $this->assertNull(DB::table('bill_charges')->value('bill_id'), 'Still inside the window.');

        $this->travel(6)->days();
        $this->assertSame(1, Bill::applyIncidentCharges());
        $this->assertSame((int) DB::table('bills')->value('id'), (int) DB::table('bill_charges')->value('bill_id'));
        $this->assertEquals($total + 500, DB::table('bills')->value('total'));
        $this->assertSame(0, Bill::applyIncidentCharges(), 'Nothing is put on twice.');
        $this->assertSame('incidents:apply-charges', (new ApplyIncidentCharges)->getName());
    }

    public function test_a_trip_not_billed_yet_gives_its_charge_to_the_run_after_the_window(): void
    {
        $this->reportAndPropose();
        $this->actingAs($this->manager)->post(route('incidents.charges.approve', $this->incident));

        $this->travel(6)->days();
        Bill::generate(null, Carbon::parse('2026-12-10'));

        $this->assertEquals(500, DB::table('bills')->value('charges_amount'));
        $this->assertNotNull(DB::table('bill_charges')->value('bill_id'));
    }

    public function test_a_contest_holds_the_charges_and_only_one_can_be_sent(): void
    {
        $this->reportAndPropose();
        $this->actingAs($this->manager)->post(route('incidents.charges.approve', $this->incident));
        $this->travelTo('2026-12-05 09:00:00');

        $this->actingAs($this->trucker)->post(route('incidents.contest', $this->incident), ['photos' => [UploadedFile::fake()->image('a.jpg')]])->assertSessionHasErrors('reason');
        $this->post(route('incidents.contest', $this->incident), ['reason' => 'It was already broken', 'photos' => [UploadedFile::fake()->image('a.jpg')]])->assertSessionHasNoErrors();

        $contest = DB::table('incident_contests')->first();
        $this->assertSame(['open', $this->trucker->id], [$contest->status, (int) $contest->filed_by]);
        Storage::disk('local')->assertExists(json_decode($contest->photos, true)[0]);
        $this->assertContains('incident_contested', DB::table('user_notifications')->where('user_id', $this->manager->id)->pluck('type')->all());

        $this->post(route('incidents.contest', $this->incident), ['reason' => 'Again'])->assertSessionHasErrors('incident');
        $this->assertDatabaseCount('incident_contests', 1);

        // Nothing takes the charge while the contest is open, however late it is.
        $this->travel(30)->days();
        Bill::generate(null, Carbon::parse('2026-12-04'));
        $this->assertSame(0, Bill::applyIncidentCharges());
        $this->assertNull(DB::table('bill_charges')->value('bill_id'));

        $this->get(route('incidents.contest.photo', [$this->incident, 0]))->assertOk();
        $this->get(route('incidents.contest.photo', [$this->incident, 1]))->assertNotFound();
        $this->get(route('incidents.show', $this->incident))->assertOk()->assertSee('It was already broken')->assertDontSee("'contest-incident'", false);
    }

    public function test_a_contest_that_is_accepted_drops_the_charges(): void
    {
        $this->contested();

        // Not the one who proposed the charges, even with the permission.
        $this->actingAs($this->logistics)->post(route('incidents.contest.decide', $this->incident), ['decision' => 'accept', 'note' => 'ok'])->assertSessionHasErrors('incident');
        $this->actingAs($this->manager)->post(route('incidents.contest.decide', $this->incident), ['decision' => 'accept'])->assertSessionHasErrors('note');
        $this->post(route('incidents.contest.decide', $this->incident), ['decision' => 'maybe', 'note' => 'x'])->assertSessionHasErrors('decision');
        $this->post(route('incidents.contest.decide', $this->incident), ['decision' => 'accept', 'note' => 'Photos show it was broken'])->assertSessionHasNoErrors();

        $charge = DB::table('bill_charges')->first();
        $this->assertSame('rejected', $charge->approval);
        $this->assertStringContainsString('Photos show it was broken', $charge->reject_reason);
        $this->assertSame('accepted', DB::table('incident_contests')->value('status'));

        // Final, and the money never moves.
        $this->post(route('incidents.contest.decide', $this->incident), ['decision' => 'deny', 'note' => 'Changed my mind'])->assertSessionHasErrors('incident');
        $this->travel(30)->days();
        Bill::generate(null, Carbon::parse('2026-12-04'));
        $this->assertEquals(0, DB::table('bills')->value('charges_amount'));

        $this->assertSame(['incident_contest_decided'], DB::table('user_notifications')->where('user_id', $this->trucker->id)->where('type', 'incident_contest_decided')->pluck('type')->all());
        $this->assertContains('incident_contest_decided', DB::table('user_notifications')->where('user_id', $this->logistics->id)->pluck('type')->all());
        $this->actingAs($this->trucker)->get(route('incidents.show', $this->incident))->assertSee('Contest accepted')->assertSee('Photos show it was broken');
    }

    public function test_a_contest_that_is_denied_lets_the_charges_go_on(): void
    {
        $this->contested();

        $this->actingAs($this->manager)->post(route('incidents.contest.decide', $this->incident), ['decision' => 'deny', 'note' => 'The report stands'])->assertSessionHasNoErrors();

        $this->assertSame('denied', DB::table('incident_contests')->value('status'));
        $this->assertSame('approved', DB::table('bill_charges')->value('approval'));

        // No wait left: the run takes it at once.
        Bill::generate(null, Carbon::parse('2026-12-04'));
        $this->assertEquals(500, DB::table('bills')->value('charges_amount'));
    }

    public function test_a_denied_contest_puts_the_charge_on_a_bill_that_already_exists(): void
    {
        $this->reportAndPropose();
        $this->actingAs($this->manager)->post(route('incidents.charges.approve', $this->incident));
        Bill::generate(null, Carbon::parse('2026-12-04'));
        $total = (float) DB::table('bills')->value('total');

        $this->actingAs($this->trucker)->post(route('incidents.contest', $this->incident), ['reason' => 'No'])->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post(route('incidents.contest.decide', $this->incident), ['decision' => 'deny', 'note' => 'It stands'])->assertSessionHasNoErrors();

        $this->assertEquals($total + 500, DB::table('bills')->value('total'));
        $this->assertDatabaseHas('bill_events', ['action' => 'Charge added']);
    }

    public function test_a_contest_needs_approved_charges_inside_the_window_and_the_right_company(): void
    {
        $this->reportAndPropose();

        // Not approved yet.
        $this->actingAs($this->trucker)->post(route('incidents.contest', $this->incident), ['reason' => 'No'])->assertSessionHasErrors('incident');

        $this->actingAs($this->manager)->post(route('incidents.charges.approve', $this->incident));

        // Another company: it does not exist for them.
        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking', 'bos_code' => '3000002']);
        $this->actingAs($this->account(Role::TRUCKER, $other))->post(route('incidents.contest', $this->incident), ['reason' => 'Not mine'])->assertNotFound();
        $this->get(route('incidents.contest.photo', [$this->incident, 0]))->assertNotFound();

        // Staff cannot contest for a company, whatever they hold.
        $this->actingAs($this->userWith('view incidents', 'contest incidents'))->post(route('incidents.contest', $this->incident), ['reason' => 'x'])->assertForbidden();

        // The time is over.
        $this->travel(6)->days();
        $this->actingAs($this->trucker)->post(route('incidents.contest', $this->incident), ['reason' => 'Late'])->assertSessionHasErrors('incident');
        $this->assertDatabaseCount('incident_contests', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('incidents'));
    }

    public function test_every_new_action_needs_its_permission(): void
    {
        $this->reportAndPropose();
        $id = $this->incident;

        foreach (['Depot', 'Finance'] as $role) {
            $this->actingAs($this->account($role));
            $this->post(route('incidents.charges.approve', $id))->assertForbidden();
            $this->post(route('incidents.charges.reject', $id), ['reason' => 'x'])->assertForbidden();
            $this->post(route('incidents.contest', $id), ['reason' => 'x'])->assertForbidden();
            $this->post(route('incidents.contest.decide', $id), ['decision' => 'deny', 'note' => 'x'])->assertForbidden();
        }

        // The trucker may contest but not decide; Logistics decides but cannot contest.
        $this->actingAs($this->trucker);
        $this->post(route('incidents.charges.approve', $id))->assertForbidden();
        $this->post(route('incidents.contest.decide', $id), ['decision' => 'deny', 'note' => 'x'])->assertForbidden();
        $this->post(route('incidents.charges.store', $id), $this->charge('Mine', 'add', 1))->assertForbidden();

        $this->actingAs($this->logistics)->post(route('incidents.contest', $id), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->manager)->post(route('incidents.charges.store', $id), $this->charge('Mine', 'add', 1))->assertForbidden();
        $this->post(route('incidents.contest', $id), ['reason' => 'x'])->assertForbidden();
    }

    public function test_the_work_queue_and_stickers_show_each_person_their_turn(): void
    {
        $this->reportAndPropose();
        $key = fn (User $user) => array_column(ActionStickers::forUser($user), 'count', 'key');

        $this->assertSame(['Incidents.to_approve' => 1], array_intersect_key($key($this->manager), ['Incidents.to_approve' => 1]));
        $this->assertArrayNotHasKey('Incidents.to_approve', $key($this->logistics), 'Their own proposal is not theirs to approve.');
        $this->assertArrayNotHasKey('Incidents.contestable', $key($this->trucker));

        $this->actingAs($this->manager)->post(route('incidents.charges.approve', $this->incident));
        $this->assertSame(1, $key($this->trucker)['Incidents.contestable']);
        $this->actingAs($this->trucker)->get(route('incidents.index', ['status' => 'contestable']))->assertOk()->assertSee('Flat tire');

        $this->post(route('incidents.contest', $this->incident), ['reason' => 'No']);
        $this->assertArrayNotHasKey('Incidents.contestable', $key($this->trucker));
        $this->assertSame(1, $key($this->manager)['Incidents.contested']);
        $this->assertArrayNotHasKey('Incidents.contested', $key($this->logistics));
        $this->actingAs($this->manager)->get(route('incidents.index', ['status' => 'contested']))->assertOk()->assertSee('Flat tire');
    }

    public function test_an_existing_database_gets_the_new_permissions_on_the_matching_roles(): void
    {
        $names = ['approve incident charges', 'contest incidents'];
        DB::table('permissions')->whereIn('name', $names)->delete();

        $migration = require database_path('migrations/2026_12_22_000001_add_incident_charge_approval.php');
        (new ReflectionMethod($migration, 'grant'))->invoke($migration);

        $held = fn (string $role) => DB::table('roles')->where('roles.name', $role)
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->whereIn('permissions.name', $names)->pluck('permissions.name')->sort()->values()->all();

        $this->assertSame(['contest incidents'], $held(Role::TRUCKER));
        $this->assertSame(['approve incident charges'], $held('Logistics'));
        $this->assertSame(['approve incident charges'], $held('Manager'));
        $this->assertSame([], $held('Depot'));
        $this->assertSame([], $held('Finance'));
    }

    public function test_charges_that_exist_before_the_change_count_as_approved(): void
    {
        $this->trip(['status' => 'closed', 'rate' => 1000, 'delivery_date' => '2026-12-04']);
        $bill = Bill::generate(null, Carbon::parse('2026-12-04'))['bills'][0]['id'];
        DB::table('bill_charges')->insert(['bill_id' => $bill, 'description' => 'Toll', 'amount' => 10, 'created_at' => now()]);

        $this->assertSame('approved', DB::table('bill_charges')->value('approval'));
    }

    private function reportAndPropose(): void
    {
        $trip = $this->trip(['status' => 'closed', 'rate' => 1000, 'delivery_date' => '2026-12-04']);
        $this->actingAs($this->logistics)->post(route('trips.incidents.store', $trip), ['type' => 'breakdown', 'happened_at' => '2026-12-04T13:30', 'description' => 'Flat tire'])
            ->assertSessionHasNoErrors();
        $this->incident = (int) DB::table('incidents')->value('id');

        $this->post(route('incidents.charges.store', $this->incident), $this->charge('Towing', 'add', 500))->assertSessionHasNoErrors();
        Setting::set(Setting::INCIDENT_CONTEST_DAYS, '5');
    }

    // Approved by the manager, then contested by the company.
    private function contested(): void
    {
        $this->reportAndPropose();
        $this->actingAs($this->manager)->post(route('incidents.charges.approve', $this->incident))->assertSessionHasNoErrors();
        $this->actingAs($this->trucker)->post(route('incidents.contest', $this->incident), ['reason' => 'It was already broken'])->assertSessionHasNoErrors();
    }

    private function charge(string $description, string $kind, float $amount): array
    {
        return ['gl_account_id' => $this->glAccount($description), 'kind' => $kind, 'amount' => $amount];
    }

    private function account(string $role, ?int $truckerId = null): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['trucker_id' => $truckerId]);
        $user->assignRole($role);

        return $user->fresh();
    }
}
