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

// An incident REPORT: the depot files it, the depot head approves it, the company can contest it, Logistics validates it
// (the depot's report and the company's contest) and a manager adds its bill charges.
class IncidentApprovalTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    private int $incident;

    private int $trip;

    private User $depot;

    private User $head;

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

        $this->depot = $this->account('Depot');
        $this->head = $this->account('Depot Head');
        $this->logistics = $this->account('Logistics');
        $this->manager = $this->account('Manager');
        $this->trucker = $this->account(Role::TRUCKER, $this->truckerId);
        Setting::set(Setting::INCIDENT_CONTEST_DAYS, '5');
        Setting::set(Setting::INCIDENT_GL_ACCOUNT, (string) $this->glAccount('Towing'));
    }

    public function test_a_filed_report_waits_for_the_depot_head_and_the_company_does_not_know_of_it(): void
    {
        $this->file();

        $incident = DB::table('incidents')->first();
        $this->assertSame(['pending', $this->depot->id], [$incident->status, (int) $incident->reported_by]);
        $this->assertSame(['incident_filed'], DB::table('user_notifications')->where('user_id', $this->head->id)->pluck('type')->all());
        foreach ([$this->depot, $this->logistics, $this->manager, $this->trucker] as $other) {
            $this->assertSame([], DB::table('user_notifications')->where('user_id', $other->id)->pluck('type')->all());
        }

        // Nothing of it reaches the company: not the page, the photo, the list, the trip.
        $this->actingAs($this->trucker);
        $this->get(route('incidents.show', $this->incident))->assertNotFound();
        $this->get(route('incidents.photo', [$this->incident, 0]))->assertNotFound();
        $this->get(route('incidents.index'))->assertOk()->assertDontSee('Flat tire');
        $this->get(route('trips.show', $this->trip))->assertOk()->assertDontSee('Truck breakdown');
        $this->post(route('incidents.contest', $this->incident), ['reason' => 'No'])->assertNotFound();

        // Staff see it, and say who has to approve it.
        $this->actingAs($this->depot)->get(route('incidents.show', $this->incident))->assertOk()
            ->assertSee('Awaiting approval')->assertSee('You filed this report, so someone else has to approve it.')
            ->assertDontSee(route('incidents.approve', $this->incident));
        $this->actingAs($this->head)->get(route('incidents.show', $this->incident))->assertOk()
            ->assertSee(route('incidents.approve', $this->incident))->assertSee('Your approval is needed.');

        // Not validated, not charged, not resolved before it is approved.
        $this->actingAs($this->logistics)->post(route('incidents.validate', $this->incident), ['decision' => 'validate'])->assertSessionHasErrors('incident');
        $this->post(route('incidents.resolve', $this->incident), ['resolution' => 'Done'])->assertSessionHasErrors('incident');
        $this->actingAs($this->manager)->post(route('incidents.charges.store', $this->incident), $this->charge(5))->assertSessionHasErrors('incident');
        $this->assertDatabaseCount('bill_charges', 0);
    }

    public function test_only_the_depot_files_a_report_not_the_trucker_nor_logistics(): void
    {
        $trip = $this->trip(['status' => 'dispatched']);

        foreach ([$this->trucker, $this->logistics, $this->manager] as $person) {
            $this->actingAs($person)->post(route('trips.incidents.store', $trip), $this->report())->assertForbidden();
        }
        $this->actingAs($this->trucker)->get(route('trips.show', $trip))->assertOk()->assertDontSee('Report an incident');
        $this->assertDatabaseCount('incidents', 0);

        // The depot and its head both can.
        $this->actingAs($this->depot)->post(route('trips.incidents.store', $trip), $this->report())->assertSessionHasNoErrors();
        $this->actingAs($this->head)->post(route('trips.incidents.store', $trip), $this->report())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('incidents', 2);
    }

    public function test_the_one_who_filed_cannot_approve_and_someone_else_can_once(): void
    {
        // A depot head files one themselves: not for them to approve.
        $trip = $this->trip(['status' => 'closed']);
        $this->actingAs($this->head)->post(route('trips.incidents.store', $trip), $this->report())->assertSessionHasNoErrors();
        $own = (int) DB::table('incidents')->value('id');
        $this->post(route('incidents.approve', $own))->assertSessionHasErrors('incident');
        $this->post(route('incidents.reject', $own), ['reason' => 'No'])->assertSessionHasErrors('incident');
        $this->assertSame('pending', DB::table('incidents')->value('status'));

        $this->file();
        $this->actingAs($this->head)->post(route('incidents.approve', $this->incident))->assertSessionHasNoErrors();
        $incident = DB::table('incidents')->where('id', $this->incident)->first();
        $this->assertSame(['open', $this->head->id], [$incident->status, (int) $incident->approved_by]);
        $this->assertSame('2026-12-09 15:00:00', $incident->contest_until, 'Five days to contest.');
        $this->assertNull($incident->validated_at);

        $this->post(route('incidents.approve', $this->incident))->assertSessionHasErrors('incident');

        // The company is told, with the date; Logistics that one waits; the depot that filed it. The head is not.
        $company = DB::table('user_notifications')->where('user_id', $this->trucker->id)->first();
        $this->assertSame('incident_reported', $company->type);
        $this->assertStringContainsString('contest it until Dec 9', $company->body);
        $this->assertSame(['incident_approved'], DB::table('user_notifications')->where('user_id', $this->logistics->id)->pluck('type')->all());
        $this->assertSame(['incident_decided'], DB::table('user_notifications')->where('user_id', $this->depot->id)->pluck('type')->all());
        $this->assertSame([], DB::table('user_notifications')->where('user_id', $this->manager->id)->pluck('type')->all());

        $this->actingAs($this->trucker)->get(route('incidents.show', $this->incident))->assertOk()
            ->assertSee('Flat tire')->assertSee(route('incidents.contest', $this->incident))->assertSee('Dec 9, 2026, 3:00 PM');
    }

    public function test_a_report_that_is_turned_down_is_never_seen_by_the_company(): void
    {
        $this->file();

        $this->actingAs($this->head)->post(route('incidents.reject', $this->incident))->assertSessionHasErrors('reason');
        $this->post(route('incidents.reject', $this->incident), ['reason' => 'The truck was not there'])->assertSessionHasNoErrors();

        $incident = DB::table('incidents')->first();
        $this->assertSame(['rejected', 'The truck was not there'], [$incident->status, $incident->reject_reason]);
        $this->assertSame(['incident_decided'], DB::table('user_notifications')->where('user_id', $this->depot->id)->pluck('type')->all());
        $this->assertSame([], DB::table('user_notifications')->where('user_id', $this->trucker->id)->pluck('type')->all());

        $this->post(route('incidents.approve', $this->incident))->assertSessionHasErrors('incident');
        $this->actingAs($this->depot)->get(route('incidents.show', $this->incident))->assertSee('Turned down')->assertSee('The truck was not there');
        $this->actingAs($this->trucker)->get(route('incidents.show', $this->incident))->assertNotFound();
    }

    public function test_logistics_validates_after_the_time_to_contest_and_then_a_manager_charges(): void
    {
        $this->fileAndApprove();

        // Inside the company's time: too early. Not for anyone else, and not for the depot that filed it.
        $this->actingAs($this->logistics)->post(route('incidents.validate', $this->incident), ['decision' => 'validate'])->assertSessionHasErrors('incident');
        $this->assertNull(DB::table('incidents')->value('validated_at'));
        $this->get(route('incidents.show', $this->incident))->assertOk()->assertSee('The company can contest it.')->assertDontSee("'validate-incident'", false);

        // Nothing can be charged before it is validated.
        $this->actingAs($this->manager)->post(route('incidents.charges.store', $this->incident), $this->charge(500))->assertSessionHasErrors('incident');

        $this->travel(6)->days();
        $this->actingAs($this->logistics)->get(route('incidents.show', $this->incident))->assertSee('Your validation is needed.')->assertSee('The company did not contest it.');
        $this->post(route('incidents.validate', $this->incident), ['decision' => 'maybe'])->assertSessionHasErrors('decision');
        $this->post(route('incidents.validate', $this->incident), ['decision' => 'validate', 'note' => 'Photos and the depot agree'])->assertSessionHasNoErrors();

        $incident = DB::table('incidents')->first();
        $this->assertSame([$this->logistics->id, 'Photos and the depot agree', 'open'], [(int) $incident->validated_by, $incident->validation_note, $incident->status]);

        // The manager is told, the company and the depot hear the outcome.
        $this->assertContains('incident_to_charge', DB::table('user_notifications')->where('user_id', $this->manager->id)->pluck('type')->all());
        $this->assertContains('incident_validated', DB::table('user_notifications')->where('user_id', $this->trucker->id)->pluck('type')->all());
        $this->assertContains('incident_validated', DB::table('user_notifications')->where('user_id', $this->depot->id)->pluck('type')->all());

        // Final.
        $this->post(route('incidents.validate', $this->incident), ['decision' => 'withdraw', 'note' => 'Changed my mind'])->assertSessionHasErrors('incident');

        // The manager charges it; Logistics, with adjust bills, cannot.
        $this->post(route('incidents.charges.store', $this->incident), $this->charge(500))->assertForbidden();
        $this->actingAs($this->manager)->get(route('incidents.show', $this->incident))->assertOk()->assertSee('action="' . route('incidents.charges.store', $this->incident) . '"', false);
        $this->post(route('incidents.charges.store', $this->incident), $this->charge(500))->assertSessionHasNoErrors();
        $this->assertSame($this->manager->id, (int) DB::table('incidents')->value('charged_by'));
    }

    public function test_a_charge_goes_on_a_billed_trip_at_once_and_on_an_unbilled_one_with_the_run(): void
    {
        $this->fileApproveAndValidate();
        Bill::generate(null, Carbon::parse('2026-12-04'));
        $total = (float) DB::table('bills')->value('total');

        $this->actingAs($this->manager)->post(route('incidents.charges.store', $this->incident), $this->charge(500))->assertSessionHasNoErrors();
        $this->assertEquals($total + 500, DB::table('bills')->value('total'));
        $this->assertSame((int) DB::table('bills')->value('id'), (int) DB::table('bill_charges')->value('bill_id'));
        $this->assertSame(0, Bill::applyIncidentCharges(), 'Nothing is put on twice.');
        $this->assertSame('incidents:apply-charges', (new ApplyIncidentCharges)->getName());
    }

    public function test_a_trip_not_billed_yet_gives_its_charge_to_the_run(): void
    {
        $this->fileApproveAndValidate();
        $this->actingAs($this->manager)->post(route('incidents.charges.store', $this->incident), $this->charge(500));
        $this->assertNull(DB::table('bill_charges')->value('bill_id'));

        Bill::generate(null, Carbon::parse('2026-12-10'));

        $this->assertEquals(500, DB::table('bills')->value('charges_amount'));
        $this->assertNotNull(DB::table('bill_charges')->value('bill_id'));
    }

    public function test_a_validated_report_stays_on_the_managers_list_until_a_charge_is_entered(): void
    {
        $this->fileApproveAndValidate();
        $key = fn () => array_column(ActionStickers::forUser($this->manager), 'count', 'key');

        // There is no way to wave it off: the manager has to put a charge on it.
        $this->assertSame(1, $key()['Incidents.to_charge']);
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('incidents.charges.none'));
        $this->actingAs($this->manager)->get(route('incidents.show', $this->incident))->assertOk()->assertDontSee('No charge needed');
        $this->post(route('incidents.charges.store', $this->incident), ['kind' => 'add'])->assertSessionHasErrors('amount');
        $this->assertSame(1, $key()['Incidents.to_charge']);

        $this->post(route('incidents.charges.store', $this->incident), $this->charge(500))->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('Incidents.to_charge', $key());

        // Taking the only charge off puts the report back on the manager's list.
        $charge = (int) DB::table('bill_charges')->value('id');
        $this->delete(route('incidents.charges.destroy', [$this->incident, $charge]))->assertSessionHasNoErrors();
        $this->assertSame(1, $key()['Incidents.to_charge']);
        $this->assertNull(DB::table('incidents')->value('charged_at'));
    }

    public function test_logistics_attaches_files_and_everyone_who_sees_the_report_opens_them(): void
    {
        $this->fileAndApprove();
        $this->actingAs($this->logistics);

        $this->post(route('incidents.files.store', $this->incident), [])->assertSessionHasErrors('files');
        $this->post(route('incidents.files.store', $this->incident), ['files' => [UploadedFile::fake()->create('notes.txt', 5, 'text/plain')]])->assertSessionHasErrors('files.0');
        $this->post(route('incidents.files.store', $this->incident), ['files' => [UploadedFile::fake()->image('loading.jpg'), UploadedFile::fake()->create('weighbridge.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();

        $files = json_decode(DB::table('incidents')->value('files'), true);
        $this->assertSame(['loading.jpg', 'weighbridge.pdf'], array_column($files, 'name'));
        Storage::disk('local')->assertExists($files[0]['path']);

        // The same dropzone and file chips as the other uploads, and the files open through a route that checks who asks.
        $this->get(route('incidents.show', $this->incident))->assertOk()->assertSee('data-drop-group', false)->assertSee('data-file-chip', false)
            ->assertSee('loading.jpg')->assertSee(route('incidents.files.show', [$this->incident, 1]));
        $this->get(route('incidents.files.show', [$this->incident, 1]))->assertOk();
        $this->get(route('incidents.files.show', [$this->incident, 2]))->assertNotFound();
        $this->actingAs($this->trucker)->get(route('incidents.files.show', [$this->incident, 0]))->assertOk();
        $this->actingAs($this->account(Role::TRUCKER, (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking', 'bos_code' => '3000002'])))
            ->get(route('incidents.files.show', [$this->incident, 0]))->assertNotFound();

        // Not the depot, the head, the manager or the company.
        foreach ([$this->depot, $this->head, $this->manager, $this->trucker] as $person) {
            $this->actingAs($person)->post(route('incidents.files.store', $this->incident), ['files' => [UploadedFile::fake()->image('x.jpg')]])->assertForbidden();
        }
        $this->assertCount(2, json_decode(DB::table('incidents')->value('files'), true));

        // At most ten in all, and a refusal keeps no file on disk.
        $before = count(Storage::disk('local')->allFiles('incidents'));
        $this->actingAs($this->logistics)->post(route('incidents.files.store', $this->incident), ['files' => array_map(fn ($i) => UploadedFile::fake()->image("p$i.jpg"), range(1, 9))])->assertSessionHasErrors('incident');
        $this->assertSame($before, count(Storage::disk('local')->allFiles('incidents')));
    }

    public function test_the_files_can_go_with_the_decision_and_a_pending_report_takes_none(): void
    {
        $this->file();
        $this->actingAs($this->logistics)->post(route('incidents.files.store', $this->incident), ['files' => [UploadedFile::fake()->image('x.jpg')]])->assertSessionHasErrors('incident');
        $this->assertNull(DB::table('incidents')->value('files'));

        $this->actingAs($this->head)->post(route('incidents.approve', $this->incident));
        $this->travel(6)->days();
        $this->actingAs($this->logistics)->post(route('incidents.validate', $this->incident), ['decision' => 'validate', 'files' => [UploadedFile::fake()->image('proof.png')]])->assertSessionHasNoErrors();

        $this->assertSame(['proof.png'], array_column(json_decode(DB::table('incidents')->value('files'), true), 'name'));
        $this->assertNotNull(DB::table('incidents')->value('validated_at'));

        // A refused decision keeps no file.
        $before = count(Storage::disk('local')->allFiles('incidents'));
        $this->post(route('incidents.validate', $this->incident), ['decision' => 'withdraw', 'note' => 'x', 'files' => [UploadedFile::fake()->image('late.png')]])->assertSessionHasErrors('incident');
        $this->assertSame($before, count(Storage::disk('local')->allFiles('incidents')));
    }
    public function test_a_contest_lets_logistics_validate_at_once_and_holds_the_charges_until_then(): void
    {
        $this->fileAndApprove();
        $this->travelTo('2026-12-05 09:00:00');

        $this->actingAs($this->trucker)->post(route('incidents.contest', $this->incident), ['photos' => [UploadedFile::fake()->image('a.jpg')]])->assertSessionHasErrors('reason');
        $this->post(route('incidents.contest', $this->incident), ['reason' => 'It was already broken', 'photos' => [UploadedFile::fake()->image('a.jpg')]])->assertSessionHasNoErrors();

        $contest = DB::table('incident_contests')->first();
        $this->assertSame(['open', $this->trucker->id], [$contest->status, (int) $contest->filed_by]);
        Storage::disk('local')->assertExists(json_decode($contest->photos, true)[0]);
        $this->assertContains('incident_contested', DB::table('user_notifications')->where('user_id', $this->logistics->id)->pluck('type')->all());

        $this->post(route('incidents.contest', $this->incident), ['reason' => 'Again'])->assertSessionHasErrors('incident');
        $this->assertDatabaseCount('incident_contests', 1);

        // Inside the window, but contested: Logistics can decide now, and sees both sides.
        $this->actingAs($this->logistics)->get(route('incidents.show', $this->incident))->assertOk()
            ->assertSee('It was already broken')->assertSee('Your validation is needed.')->assertSee('The company contested this report.');
        $this->get(route('incidents.contest.photo', [$this->incident, 0]))->assertOk();
        $this->get(route('incidents.contest.photo', [$this->incident, 1]))->assertNotFound();

        // No charge before it is decided, however late it is.
        $this->travel(30)->days();
        $this->actingAs($this->manager)->post(route('incidents.charges.store', $this->incident), $this->charge(500))->assertSessionHasErrors('incident');
        Bill::generate(null, Carbon::parse('2026-12-04'));
        $this->assertSame(0, Bill::applyIncidentCharges());
    }

    public function test_validating_a_contested_report_denies_the_contest(): void
    {
        $this->contested();

        $this->actingAs($this->logistics)->post(route('incidents.validate', $this->incident), ['decision' => 'validate', 'note' => 'The depot photos show it'])->assertSessionHasNoErrors();

        $this->assertSame('denied', DB::table('incident_contests')->value('status'));
        $this->assertSame('The depot photos show it', DB::table('incident_contests')->value('decision_note'));
        $this->assertSame('open', DB::table('incidents')->value('status'));

        // The window is over now: a manager charges it and a bill takes it.
        $this->actingAs($this->manager)->post(route('incidents.charges.store', $this->incident), $this->charge(500))->assertSessionHasNoErrors();
        Bill::generate(null, Carbon::parse('2026-12-04'));
        $this->assertEquals(500, DB::table('bills')->value('charges_amount'));
        $this->actingAs($this->trucker)->get(route('incidents.show', $this->incident))->assertSee('Contest denied')->assertSee('The depot photos show it');
    }

    public function test_withdrawing_a_contested_report_accepts_the_contest_and_drops_the_report(): void
    {
        $this->contested();

        $this->actingAs($this->logistics)->post(route('incidents.validate', $this->incident), ['decision' => 'withdraw'])->assertSessionHasErrors('note');
        $this->post(route('incidents.validate', $this->incident), ['decision' => 'withdraw', 'note' => 'Loading photo shows it was broken'])->assertSessionHasNoErrors();

        $this->assertSame('withdrawn', DB::table('incidents')->value('status'));
        $this->assertSame('accepted', DB::table('incident_contests')->value('status'));

        // Final: no more decisions, no charge, no bill.
        $this->post(route('incidents.validate', $this->incident), ['decision' => 'validate'])->assertSessionHasErrors('incident');
        $this->actingAs($this->manager)->post(route('incidents.charges.store', $this->incident), $this->charge(5))->assertSessionHasErrors('incident');
        $this->travel(30)->days();
        Bill::generate(null, Carbon::parse('2026-12-04'));
        $this->assertDatabaseCount('bill_charges', 0);

        $this->assertContains('incident_validated', DB::table('user_notifications')->where('user_id', $this->trucker->id)->pluck('type')->all());
        $this->assertNotContains('incident_to_charge', DB::table('user_notifications')->where('user_id', $this->manager->id)->pluck('type')->all());
        $this->actingAs($this->trucker)->get(route('incidents.show', $this->incident))->assertSee('Withdrawn')->assertSee('Contest accepted')->assertSee('Loading photo shows it was broken');
    }

    public function test_logistics_can_also_withdraw_a_report_nobody_contested(): void
    {
        $this->fileAndApprove();
        $this->travel(6)->days();

        $this->actingAs($this->logistics)->post(route('incidents.validate', $this->incident), ['decision' => 'withdraw', 'note' => 'The depot got the truck wrong'])->assertSessionHasNoErrors();

        $this->assertSame('withdrawn', DB::table('incidents')->value('status'));
        $this->assertDatabaseCount('incident_contests', 0);
    }

    public function test_with_no_wait_logistics_validates_right_after_the_approval(): void
    {
        Setting::set(Setting::INCIDENT_CONTEST_DAYS, '0');
        $this->fileAndApprove();
        $this->assertNull(DB::table('incidents')->value('contest_until'));

        $this->actingAs($this->logistics)->post(route('incidents.validate', $this->incident), ['decision' => 'validate'])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('incidents')->value('validated_at'));
    }

    public function test_the_filer_cannot_validate_and_a_contest_needs_the_right_company_and_time(): void
    {
        $this->fileAndApprove();
        $this->travelTo('2026-12-05 09:00:00');
        $this->actingAs($this->trucker)->post(route('incidents.contest', $this->incident), ['reason' => 'x'])->assertSessionHasNoErrors();

        // Another company: the report does not exist for them.
        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking', 'bos_code' => '3000002']);
        $this->actingAs($this->account(Role::TRUCKER, $other))->post(route('incidents.contest', $this->incident), ['reason' => 'Not mine'])->assertNotFound();
        $this->get(route('incidents.contest.photo', [$this->incident, 0]))->assertNotFound();

        // Staff cannot contest for a company, whatever they hold.
        $this->actingAs($this->userWith('view incidents', 'contest incidents'))->post(route('incidents.contest', $this->incident), ['reason' => 'x'])->assertForbidden();

        // A Logistics who also filed it cannot validate it.
        DB::table('incidents')->update(['reported_by' => $this->logistics->id]);
        $this->actingAs($this->trucker)->post(route('incidents.contest', $this->incident), ['reason' => 'Mine'])->assertSessionHasErrors('incident');
        $this->actingAs($this->logistics)->post(route('incidents.validate', $this->incident), ['decision' => 'validate'])->assertSessionHasErrors('incident');

        // The time is over, and a validated report cannot be contested.
        DB::table('incidents')->update(['reported_by' => $this->depot->id]);
        $this->travelTo('2026-12-12 09:00:00');
        $this->actingAs($this->trucker)->post(route('incidents.contest', $this->incident), ['reason' => 'Late'])->assertSessionHasErrors('incident');
        $this->assertDatabaseCount('incident_contests', 1);
    }

    public function test_the_floating_bar_holds_only_the_step_that_person_owes(): void
    {
        $bar = fn (User $person) => $this->actingAs($person)->get(route('incidents.show', $this->incident))->assertOk()->getContent();
        $has = fn (string $html) => str_contains($html, 'data-action-bar');

        $this->file();
        // Pending: the depot head's turn, nobody else's (the filer neither).
        $html = $bar($this->head);
        $this->assertTrue($has($html));
        $this->assertStringContainsString('Your approval is needed.', substr($html, (int) strpos($html, 'data-action-bar')));
        foreach ([$this->depot, $this->logistics, $this->manager] as $person) {
            $this->assertFalse($has($bar($person)), 'No bar while the depot head has to approve.');
        }

        // Approved, inside the company's time: its turn to contest; Logistics has nothing to do, and no "Mark as resolved" yet.
        $this->actingAs($this->head)->post(route('incidents.approve', $this->incident));
        $this->assertStringContainsString('You can contest this report.', substr($bar($this->trucker), (int) strpos($bar($this->trucker), 'data-action-bar')));
        foreach ([$this->logistics, $this->manager, $this->head] as $person) {
            $this->assertFalse($has($bar($person)));
        }

        // Past the time: Logistics validates.
        $this->travel(6)->days();
        $html = $bar($this->logistics);
        $this->assertStringContainsString('Your validation is needed.', substr($html, (int) strpos($html, 'data-action-bar')));
        $this->assertFalse($has($bar($this->trucker)));

        // Validated: the manager enters the charge, then Logistics can close it.
        $this->actingAs($this->logistics)->post(route('incidents.validate', $this->incident), ['decision' => 'validate']);
        $html = $bar($this->manager);
        $this->assertStringContainsString('Enter the charge for this report.', substr($html, (int) strpos($html, 'data-action-bar')));
        $html = $bar($this->logistics);
        $this->assertStringContainsString('When it is dealt with', substr($html, (int) strpos($html, 'data-action-bar')));

        $this->actingAs($this->manager)->post(route('incidents.charges.store', $this->incident), $this->charge(500));
        $this->assertFalse($has($bar($this->manager)), 'Charged: nothing left for the manager.');
    }
    public function test_the_resolve_dialog_shows_the_bill_charges_of_the_report(): void
    {
        $this->fileApproveAndValidate();

        // Nothing charged yet: it says so.
        $this->actingAs($this->logistics)->get(route('incidents.show', $this->incident))->assertOk()->assertSee('No bill charges on this report.');

        $this->actingAs($this->manager)->post(route('incidents.charges.store', $this->incident), $this->charge(254, 'deduct', 'Hauling fees'));
        $page = $this->actingAs($this->logistics)->get(route('incidents.show', $this->incident))->assertOk();
        $html = $page->getContent();
        $dialog = substr($html, (int) strpos($html, 'value="resolve-incident"'));

        $this->assertStringContainsString('Bill charges', $dialog);
        $this->assertStringContainsString('Hauling fees', $dialog);
        $this->assertStringContainsString('₱254.00', $dialog);
        $this->assertStringNotContainsString('No bill charges on this report.', $dialog);
    }
    public function test_every_action_needs_its_permission(): void
    {
        $this->file();
        $id = $this->incident;

        foreach (['Finance', Role::TRUCKER] as $role) {
            $this->actingAs($this->account($role, $role === Role::TRUCKER ? $this->truckerId : null));
            $this->post(route('incidents.approve', $id))->assertForbidden();
            $this->post(route('incidents.reject', $id), ['reason' => 'x'])->assertForbidden();
            $this->post(route('incidents.validate', $id), ['decision' => 'validate'])->assertForbidden();
            $this->post(route('incidents.charges.store', $id), $this->charge(1))->assertForbidden();
        }

        // Each does only their part: the depot files, the head approves, Logistics validates, the manager charges.
        $this->actingAs($this->depot);
        $this->post(route('incidents.approve', $id))->assertForbidden();
        $this->post(route('incidents.validate', $id), ['decision' => 'validate'])->assertForbidden();
        $this->post(route('incidents.charges.store', $id), $this->charge(1))->assertForbidden();
        $this->post(route('incidents.contest', $id), ['reason' => 'x'])->assertForbidden();

        $this->actingAs($this->head);
        $this->post(route('incidents.validate', $id), ['decision' => 'validate'])->assertForbidden();
        $this->post(route('incidents.charges.store', $id), $this->charge(1))->assertForbidden();

        $this->actingAs($this->logistics);
        $this->post(route('incidents.approve', $id))->assertForbidden();
        $this->post(route('incidents.reject', $id), ['reason' => 'x'])->assertForbidden();
        $this->post(route('incidents.charges.store', $id), $this->charge(1))->assertForbidden();
        $this->post(route('incidents.contest', $id), ['reason' => 'x'])->assertForbidden();

        $this->actingAs($this->manager);
        $this->post(route('incidents.approve', $id))->assertForbidden();
        $this->post(route('incidents.validate', $id), ['decision' => 'validate'])->assertForbidden();
        $this->post(route('trips.incidents.store', $this->trip), $this->report())->assertForbidden();
        $this->post(route('incidents.contest', $id), ['reason' => 'x'])->assertForbidden();
    }

    public function test_the_work_queue_and_stickers_show_each_person_their_turn(): void
    {
        $key = fn (User $user) => array_column(ActionStickers::forUser($user), 'count', 'key');
        $this->file();

        $this->assertSame(1, $key($this->head)['Incidents.pending']);
        $this->assertArrayNotHasKey('Incidents.pending', $key($this->depot), 'Not theirs to approve.');
        $this->actingAs($this->head)->get(route('incidents.index', ['status' => 'pending']))->assertOk()->assertSee('Flat tire');

        $this->post(route('incidents.approve', $this->incident));
        $this->assertArrayNotHasKey('Incidents.pending', $key($this->head));
        $this->assertSame(1, $key($this->trucker)['Incidents.contestable']);
        $this->assertArrayNotHasKey('Incidents.to_validate', $key($this->logistics), 'Not yet: the company can still contest.');
        $this->actingAs($this->trucker)->get(route('incidents.index', ['status' => 'contestable']))->assertOk()->assertSee('Flat tire');
        $this->get(route('incidents.index', ['status' => 'pending']))->assertOk()->assertDontSee('Flat tire');

        $this->post(route('incidents.contest', $this->incident), ['reason' => 'No']);
        $this->assertArrayNotHasKey('Incidents.contestable', $key($this->trucker));
        $this->assertSame(1, $key($this->logistics)['Incidents.to_validate']);
        $this->actingAs($this->logistics)->get(route('incidents.index', ['status' => 'to_validate']))->assertOk()->assertSee('Flat tire');
        $this->assertArrayNotHasKey('Incidents.to_charge', $key($this->manager));

        $this->post(route('incidents.validate', $this->incident), ['decision' => 'validate']);
        $this->assertArrayNotHasKey('Incidents.to_validate', $key($this->logistics));
        $this->assertSame(1, $key($this->manager)['Incidents.to_charge']);
        $this->actingAs($this->manager)->get(route('incidents.index', ['status' => 'to_charge']))->assertOk()->assertSee('Flat tire');
    }

    public function test_the_menu_shows_incidents_to_everyone_who_has_a_part_in_them(): void
    {
        foreach ([$this->depot, $this->head, $this->logistics, $this->manager, $this->trucker] as $person) {
            $this->actingAs($person)->get(route('dashboard'))->assertOk()->assertSee(route('incidents.index'));
        }
    }

    public function test_an_existing_database_gets_the_new_permissions_and_loses_the_old_ones(): void
    {
        // The state before this change.
        DB::table('permissions')->whereIn('name', ['validate incidents', 'charge incidents'])->delete();
        \Spatie\Permission\Models\Role::findByName('Manager')->givePermissionTo('approve incidents');
        \Spatie\Permission\Models\Role::findByName('Logistics')->givePermissionTo('report incidents');
        DB::table('incidents')->insert(['trip_id' => $this->trip(['status' => 'closed']), 'truck_id' => $this->truckId, 'trucker_id' => $this->truckerId, 'type' => 'delay',
            'happened_at' => now(), 'description' => 'Old', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);

        $migration = require database_path('migrations/2026_12_22_000005_add_incident_validation_and_charging.php');
        (new ReflectionMethod($migration, 'permissions'))->invoke($migration);

        $held = fn (string $role) => DB::table('roles')->where('roles.name', $role)
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->whereIn('permissions.name', ['approve incidents', 'report incidents', 'validate incidents', 'charge incidents'])->pluck('permissions.name')->sort()->values()->all();

        $this->assertSame(['validate incidents'], $held('Logistics'), 'It validates, the depot files.');
        $this->assertSame(['charge incidents'], $held('Manager'), 'It charges, the depot head approves.');
        $this->assertSame(['approve incidents', 'report incidents'], $held('Depot Head'));
        $this->assertSame(['report incidents'], $held('Depot'));
        $this->assertSame([], $held(Role::TRUCKER));
    }

    // The depot files the report from the trip page.
    private function file(): void
    {
        $this->trip = $this->trip(['status' => 'closed', 'rate' => 1000, 'delivery_date' => '2026-12-04']);
        $this->actingAs($this->depot)->post(route('trips.incidents.store', $this->trip), $this->report(['photos' => [UploadedFile::fake()->image('flat.jpg')]]))
            ->assertSessionHasNoErrors();
        $this->incident = (int) DB::table('incidents')->orderByDesc('id')->value('id');
    }

    private function fileAndApprove(): void
    {
        $this->file();
        $this->actingAs($this->head)->post(route('incidents.approve', $this->incident))->assertSessionHasNoErrors();
    }

    // Approved, the time to contest passed, validated by Logistics.
    private function fileApproveAndValidate(): void
    {
        $this->fileAndApprove();
        $this->travel(6)->days();
        $this->actingAs($this->logistics)->post(route('incidents.validate', $this->incident), ['decision' => 'validate'])->assertSessionHasNoErrors();
    }

    // Approved, then contested by the company (inside its time), not decided.
    private function contested(): void
    {
        $this->fileAndApprove();
        $this->actingAs($this->trucker)->post(route('incidents.contest', $this->incident), ['reason' => 'It was already broken'])->assertSessionHasNoErrors();
    }

    private function report(array $attributes = []): array
    {
        return $attributes + ['type' => 'breakdown', 'happened_at' => '2026-12-04T13:30', 'description' => 'Flat tire'];
    }

    private function charge(float $amount, string $kind = 'add', ?string $name = null): array
    {
        // A charge is named after the one account of System Configuration.
        if ($name !== null) {
            Setting::set(Setting::INCIDENT_GL_ACCOUNT, (string) $this->glAccount($name));
        }

        return ['kind' => $kind, 'amount' => $amount];
    }

    private function account(string $role, ?int $truckerId = null): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['trucker_id' => $truckerId]);
        $user->assignRole($role);

        return $user->fresh();
    }
}
