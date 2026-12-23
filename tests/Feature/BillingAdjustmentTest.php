<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\ActionStickers;
use Database\Seeders\BusinessRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// Billing adjustment requests: a trucker asks for a positive or negative amount on its next bill, Approver 01 reviews it,
// Approver 02 sets the final amount, and the weekly run carries the approved amount onto the next bill, once. The two approvers
// are people of the approval matrix (adjustment_first / adjustment_final), not permissions.
class BillingAdjustmentTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    private User $trucker;

    private User $logistics;

    private User $manager;

    private User $finance;

    private int $bill;

    private int $billTrip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-09 09:00:00');
        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);
        $this->makeTruckingData();

        $this->trucker = $this->account(Role::TRUCKER, $this->truckerId);
        $this->logistics = $this->account('Logistics');
        $this->manager = $this->account('Manager');
        $this->finance = $this->account('Finance');
        Setting::set(Setting::ADJUSTMENT_GL_ACCOUNT, (string) $this->glAccount('Billing adjustment'));

        // The earlier bill the concerns are about, with one trip on it.
        $this->bill = $this->billFor($this->truckerId, 'TST000001', 'closed');
        $this->billTrip = $this->trip(['status' => 'closed', 'bill_id' => $this->bill, 'delivery_date' => '2026-11-27']);
    }

    /* -------- Who may do what -------- */

    public function test_the_trucker_asks_and_only_the_two_approvers_answer(): void
    {
        // Asking is the trucker's: not Logistics, Finance nor the depot, and not a Super Admin (it has no company).
        foreach ([$this->logistics, $this->manager, $this->finance, $this->account('Depot'), $this->superAdmin()] as $person) {
            $this->actingAs($person)->get(route('adjustments.create'))->assertForbidden();
            $this->post(route('adjustments.store'), $this->input())->assertForbidden();
        }
        $this->assertDatabaseCount('billing_adjustments', 0);

        // The depot cannot open the list; staff who view and the trucker can.
        $this->actingAs($this->account('Depot'))->get(route('adjustments.index'))->assertForbidden();
        $this->actingAs($this->finance)->get(route('adjustments.index'))->assertOk();
        $this->actingAs($this->trucker)->get(route('adjustments.index'))->assertOk()->assertSee('Request an adjustment');
        $this->actingAs($this->finance)->get(route('adjustments.index'))->assertDontSee('Request an adjustment');

        $id = $this->request();

        // Each approval is its own person: Approver 01 cannot give the 2nd, Approver 02 cannot give the 1st, Finance neither.
        $this->actingAs($this->manager)->post(route('adjustments.first', $id), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->finance)->post(route('adjustments.first', $id), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->trucker)->post(route('adjustments.first', $id), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->logistics)->post(route('adjustments.final', $id), ['decision' => 'approve', 'amount' => 10])->assertForbidden();
        $this->actingAs($this->trucker)->post(route('adjustments.final', $id), ['decision' => 'approve', 'amount' => 10])->assertForbidden();
        $this->assertSame('for_first', DB::table('billing_adjustments')->value('status'));
    }

    public function test_a_role_alone_gives_no_approval_but_a_person_on_the_level_does(): void
    {
        $id = $this->request();
        $plain = User::factory()->create();
        $plain->assignRole('Finance');

        $this->actingAs($plain)->post(route('adjustments.first', $id), ['decision' => 'approve'])->assertForbidden();

        // Picked in the matrix, a person with no role at all can give it (and sees every company's requests).
        $nobody = $this->approving(User::factory()->create(), 'adjustment_first');
        $this->actingAs($nobody)->get(route('adjustments.show', $id))->assertOk()->assertSee('Send to Approver 02');
        $this->post(route('adjustments.first', $id), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('for_final', DB::table('billing_adjustments')->value('status'));
    }

    /* -------- The request -------- */

    public function test_a_request_is_checked_and_saved_with_its_bill_and_trip(): void
    {
        $this->actingAs($this->trucker);

        foreach ([['amount' => ''], ['amount' => '0'], ['amount' => '-5'], ['amount' => '10.555'], ['type' => 'sideways'], ['explanation' => ''], ['bill_id' => '']] as $bad) {
            $this->post(route('adjustments.store'), $bad + $this->input())->assertSessionHasErrors(array_key_first($bad));
        }
        $this->assertDatabaseCount('billing_adjustments', 0);

        // A bill of another company, a disapproved bill and a trip that is not on the bill are all refused.
        $other = $this->otherCompany();
        $theirs = $this->billFor($other, 'OTH000001', 'closed');
        $this->post(route('adjustments.store'), ['bill_id' => $theirs] + $this->input())->assertSessionHasErrors('adjustment');
        $archived = $this->billFor($this->truckerId, 'TST000002', 'archived');
        $this->post(route('adjustments.store'), ['bill_id' => $archived] + $this->input())->assertSessionHasErrors('adjustment');
        $elsewhere = $this->trip(['status' => 'closed', 'bill_id' => $archived]);
        $this->post(route('adjustments.store'), ['trip_id' => $elsewhere] + $this->input())->assertSessionHasErrors('adjustment');
        $this->assertDatabaseCount('billing_adjustments', 0);

        $response = $this->post(route('adjustments.store'), $this->input(['type' => 'negative', 'amount' => '250.50', 'trip_id' => $this->billTrip]));
        $id = (int) DB::table('billing_adjustments')->value('id');
        $response->assertRedirect(route('adjustments.show', $id));

        $row = DB::table('billing_adjustments')->first();
        $this->assertSame(['for_first', 'negative', $this->bill, $this->billTrip, $this->truckerId, $this->trucker->id], [$row->status, $row->type, (int) $row->bill_id, (int) $row->trip_id, (int) $row->trucker_id, (int) $row->requested_by]);
        $this->assertEquals(250.50, $row->requested_amount);
        $this->assertNull($row->final_amount);

        // Approver 01 is told, and nobody else (not Approver 02 yet, not the company).
        $this->assertSame(['adjustment_requested'], DB::table('user_notifications')->where('user_id', $this->logistics->id)->pluck('type')->all());
        foreach ([$this->manager, $this->finance, $this->trucker] as $other) {
            $this->assertSame([], DB::table('user_notifications')->where('user_id', $other->id)->pluck('type')->all());
        }
    }

    public function test_a_company_only_sees_its_own_requests(): void
    {
        $mine = $this->request();
        $other = $this->otherCompany();
        $theirs = DB::table('billing_adjustments')->insertGetId([
            'trucker_id' => $other, 'bill_id' => $this->billFor($other, 'OTH000001', 'closed'), 'type' => 'positive', 'requested_amount' => 77, 'explanation' => 'Their own concern',
            'status' => 'for_first', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->trucker)->get(route('adjustments.index'))->assertOk()->assertSee(route('adjustments.show', $mine), false)->assertDontSee('Their own concern')->assertDontSee(route('adjustments.show', $theirs), false);
        $this->get(route('adjustments.show', $theirs))->assertNotFound();

        $this->actingAs($this->logistics)->get(route('adjustments.index'))->assertOk()->assertSee(route('adjustments.show', $mine), false)->assertSee(route('adjustments.show', $theirs), false);
    }

    /* -------- The two approvals -------- */

    public function test_two_levels_and_the_final_amount_is_the_one_that_counts(): void
    {
        $id = $this->request(['amount' => '1500']);

        // Approver 02 cannot answer before Approver 01 has.
        $this->actingAs($this->manager)->post(route('adjustments.final', $id), ['decision' => 'approve', 'amount' => 1500])->assertSessionHasErrors('adjustment');
        $this->assertSame('for_first', DB::table('billing_adjustments')->value('status'));
        $this->actingAs($this->manager)->get(route('adjustments.show', $id))->assertOk()->assertDontSee(route('adjustments.final', $id), false);

        $this->actingAs($this->logistics)->post(route('adjustments.first', $id), ['decision' => 'approve', 'note' => 'Looks right'])->assertSessionHasNoErrors();
        $row = DB::table('billing_adjustments')->first();
        $this->assertSame(['for_final', $this->logistics->id, 'Looks right'], [$row->status, (int) $row->first_by, $row->first_note]);
        $this->assertDatabaseCount('bill_charges', 0);

        // Approver 02 is told only now; a second answer from Approver 01 is refused.
        $this->assertSame(['adjustment_to_final'], DB::table('user_notifications')->where('user_id', $this->manager->id)->pluck('type')->all());
        $this->actingAs($this->logistics)->post(route('adjustments.first', $id), ['decision' => 'reject', 'note' => 'Changed my mind'])->assertSessionHasErrors('adjustment');

        // Approver 02 sets another amount: that one is applied, and the company is told what happened to its ask.
        $this->actingAs($this->manager)->post(route('adjustments.final', $id), ['decision' => 'approve', 'amount' => '1200.00'])
            ->assertSessionHasNoErrors()->assertSessionHas('celebrate', 'adjustment-approved');
        $row = DB::table('billing_adjustments')->first();
        $this->assertSame(['approved', $this->manager->id], [$row->status, (int) $row->final_by]);
        $this->assertEquals(1500, $row->requested_amount);
        $this->assertEquals(1200, $row->final_amount);

        $charge = DB::table('bill_charges')->sole();
        $this->assertEquals(1200, $charge->amount);
        $this->assertNull($charge->bill_id);
        $this->assertSame($id, (int) $charge->adjustment_id);
        $this->assertSame('Billing adjustment', $charge->description);

        $told = DB::table('user_notifications')->where('user_id', $this->trucker->id)->sole();
        $this->assertSame('adjustment_decided', $told->type);
        $this->assertStringContainsString('+₱1,200.00', $told->title);
        $this->assertStringContainsString('you asked for +₱1,500.00', $told->body);

        // Decided is decided.
        $this->post(route('adjustments.final', $id), ['decision' => 'approve', 'amount' => 5])->assertSessionHasErrors('adjustment');
        $this->post(route('adjustments.final', $id), ['decision' => 'reject', 'note' => 'No'])->assertSessionHasErrors('adjustment');
        $this->assertDatabaseCount('bill_charges', 1);
    }

    public function test_a_negative_request_becomes_a_deduction(): void
    {
        $id = $this->request(['type' => 'negative', 'amount' => '300']);
        $this->approve($id, 250);

        $this->assertEquals(-250, DB::table('bill_charges')->value('amount'));
        $this->actingAs($this->trucker)->get(route('adjustments.show', $id))->assertOk()->assertSee('−₱250.00');
    }

    public function test_turned_down_at_either_level_puts_nothing_on_a_bill_and_tells_the_company_why(): void
    {
        $first = $this->request();
        $this->actingAs($this->logistics)->post(route('adjustments.first', $first), ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->post(route('adjustments.first', $first), ['decision' => 'reject', 'note' => 'The bill was right'])->assertSessionHasNoErrors();
        $this->assertSame(['rejected', 'first'], [DB::table('billing_adjustments')->where('id', $first)->value('status'), DB::table('billing_adjustments')->where('id', $first)->value('rejected_level')]);

        $second = $this->request();
        $this->actingAs($this->logistics)->post(route('adjustments.first', $second), ['decision' => 'approve']);
        $this->actingAs($this->manager)->post(route('adjustments.final', $second), ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->post(route('adjustments.final', $second), ['decision' => 'reject', 'note' => 'Not agreed'])->assertSessionHasNoErrors();
        $this->assertSame(['rejected', 'final'], [DB::table('billing_adjustments')->where('id', $second)->value('status'), DB::table('billing_adjustments')->where('id', $second)->value('rejected_level')]);

        $this->assertDatabaseCount('bill_charges', 0);
        $bodies = DB::table('user_notifications')->where('user_id', $this->trucker->id)->pluck('body')->all();
        $this->assertSame(['The bill was right', 'Not agreed'], $bodies);
        $this->actingAs($this->trucker)->get(route('adjustments.show', $second))->assertOk()->assertSee('Not agreed')->assertSee('Turned down');
    }

    public function test_it_cannot_be_approved_without_a_gl_account_but_can_be_turned_down(): void
    {
        Setting::set(Setting::ADJUSTMENT_GL_ACCOUNT, '');
        $id = $this->request();
        $this->actingAs($this->logistics)->post(route('adjustments.first', $id), ['decision' => 'approve']);

        $this->actingAs($this->manager)->post(route('adjustments.final', $id), ['decision' => 'approve', 'amount' => 100])->assertSessionHasErrors('adjustment');
        $this->assertSame('for_final', DB::table('billing_adjustments')->value('status'));
        $this->assertDatabaseCount('bill_charges', 0);
        $this->get(route('adjustments.show', $id))->assertOk()->assertSee('No GL account yet.')->assertDontSee('approve-adjustment', false)->assertSee('reject-adjustment-final', false);

        $this->post(route('adjustments.final', $id), ['decision' => 'reject', 'note' => 'No'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', DB::table('billing_adjustments')->value('status'));
    }

    public function test_the_final_amount_must_be_above_zero(): void
    {
        $id = $this->request();
        $this->actingAs($this->logistics)->post(route('adjustments.first', $id), ['decision' => 'approve']);

        foreach (['', '0', '-3', 'abc'] as $amount) {
            $this->actingAs($this->manager)->post(route('adjustments.final', $id), ['decision' => 'approve', 'amount' => $amount])->assertSessionHasErrors('amount');
        }
        $this->assertSame('for_final', DB::table('billing_adjustments')->value('status'));
    }

    /* -------- Carried to the next bill, once -------- */

    public function test_the_approved_amount_goes_on_the_next_bill_and_never_twice(): void
    {
        $id = $this->request(['amount' => '1000']);
        $this->approve($id, 800);

        // Nothing is billed yet: it waits, and says so.
        $this->actingAs($this->trucker)->get(route('adjustments.show', $id))->assertOk()->assertSee('Waiting for the next billing run.');

        $this->trip(['status' => 'closed', 'delivery_date' => '2026-12-04', 'rate' => 1000]);
        $made = Bill::generate(null, Carbon::parse('2026-12-06'))['bills'];
        $this->assertCount(1, $made);

        $bill = DB::table('bills')->where('id', $made[0]['id'])->first();
        $this->assertEquals(800, $bill->charges_amount);
        $this->assertEquals(1000 + 120 + 800, $bill->total, 'Trip + VAT, and the adjustment with no tax.');
        $this->assertSame($bill->id, (int) DB::table('bill_charges')->where('adjustment_id', $id)->value('bill_id'));
        $this->assertDatabaseHas('bill_events', ['bill_id' => $bill->id, 'action' => 'Charge added']);

        // The next run, with a new trip, does not take it again.
        $this->trip(['status' => 'closed', 'delivery_date' => '2026-12-05', 'rate' => 500]);
        $second = Bill::generate(null, Carbon::parse('2026-12-06'))['bills'][0]['id'];
        $this->assertEquals(0, DB::table('bills')->where('id', $second)->value('charges_amount'));
        $this->assertSame(1, DB::table('bill_charges')->where('adjustment_id', $id)->count());

        // Everyone sees where it went: the request page and the bill.
        $this->get(route('adjustments.show', $id))->assertOk()->assertSee('Applied.')->assertSee($bill->number)->assertSee('It is never applied again.');
        $this->actingAs($this->trucker)->get(route('bills.show', $bill->id))->assertOk()
            ->assertSee('Billing adjustment #' . $id)->assertSee(route('adjustments.show', $id), false);
    }

    public function test_it_waits_while_the_trucker_has_nothing_to_bill(): void
    {
        $id = $this->request();
        $this->approve($id, 100);

        // Another company's run does not take it.
        $this->trip(['status' => 'closed', 'delivery_date' => '2026-12-04', 'rate' => 700, 'trucker_id' => $this->otherCompany(), 'truck_id' => $this->otherTruck()]);
        Bill::generate(null, Carbon::parse('2026-12-06'));

        $this->assertNull(DB::table('bill_charges')->where('adjustment_id', $id)->value('bill_id'));
        $this->assertEquals(0, DB::table('bills')->where('trucker_id', $this->otherCompany())->sum('charges_amount'));
        $this->assertSame(1, DB::table('bills')->where('trucker_id', $this->otherCompany())->count(), 'The other company was billed, without it.');
    }

    public function test_a_deduction_larger_than_the_bill_stays_off_and_the_run_still_works(): void
    {
        $id = $this->request(['type' => 'negative', 'amount' => '90000']);
        $this->approve($id, 90000);

        $this->trip(['status' => 'closed', 'delivery_date' => '2026-12-04', 'rate' => 1000]);
        $bill = Bill::generate(null, Carbon::parse('2026-12-06'))['bills'][0]['id'];

        $this->assertEquals(0, DB::table('bills')->where('id', $bill)->value('charges_amount'));
        $this->assertNull(DB::table('bill_charges')->where('adjustment_id', $id)->value('bill_id'));
    }

    public function test_a_disapproved_bill_hands_the_adjustment_to_the_next_bill_and_it_is_still_applied_once(): void
    {
        $id = $this->request();
        $this->approve($id, 400);

        $this->trip(['status' => 'closed', 'delivery_date' => '2026-12-04', 'rate' => 1000]);
        $first = Bill::generate(null, Carbon::parse('2026-12-06'))['bills'][0]['id'];
        DB::table('bills')->where('id', $first)->update(['status' => 'for_logistics']);

        $this->actingAs($this->logistics)->post(route('bills.disapprove', $first), ['reason' => 'Wrong rate'])->assertSessionHasNoErrors();
        $this->assertSame('archived', DB::table('bills')->where('id', $first)->value('status'));
        // The archived bill keeps its copy; a waiting one is made for the next bill.
        $this->assertSame(1, DB::table('bill_charges')->where('adjustment_id', $id)->where('bill_id', $first)->count());
        $this->assertSame(1, DB::table('bill_charges')->where('adjustment_id', $id)->whereNull('bill_id')->count());

        $next = Bill::generate(null, Carbon::parse('2026-12-06'))['bills'][0]['id'];
        $this->assertEquals(400, DB::table('bills')->where('id', $next)->value('charges_amount'));

        // Live on exactly one bill that is not archived, and the page says which.
        $live = DB::table('bill_charges')->join('bills', 'bills.id', '=', 'bill_charges.bill_id')->where('bill_charges.adjustment_id', $id)->where('bills.status', '!=', 'archived')->count();
        $this->assertSame(1, $live);
        $this->actingAs($this->trucker)->get(route('adjustments.show', $id))->assertSee(DB::table('bills')->where('id', $next)->value('number'));
    }

    public function test_an_adjustment_follows_the_charging_company_of_the_bill_it_is_about(): void
    {
        // Two depots with two charging companies: the run makes two bills for the trucker.
        $other = (int) DB::table('depots')->insertGetId(['name' => 'SECOND DEPOT', 'profit_center' => 'P2', 'charging_company' => 'Beta Foods']);
        DB::table('depots')->where('id', $this->depotId)->update(['charging_company' => 'Alpha Foods']);

        $about = $this->billFor($this->truckerId, 'TST000003', 'closed', 'Beta Foods');
        $id = DB::table('billing_adjustments')->insertGetId([
            'trucker_id' => $this->truckerId, 'bill_id' => $about, 'type' => 'positive', 'requested_amount' => 300, 'explanation' => 'Beta bill short',
            'status' => 'for_final', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->manager)->post(route('adjustments.final', $id), ['decision' => 'approve', 'amount' => 300])->assertSessionHasNoErrors();

        $this->trip(['status' => 'closed', 'delivery_date' => '2026-12-04', 'rate' => 1000]);
        $this->trip(['status' => 'closed', 'delivery_date' => '2026-12-04', 'rate' => 2000, 'depot_id' => $other]);
        Bill::generate(null, Carbon::parse('2026-12-06'));

        $beta = DB::table('bills')->where('charging_company', 'Beta Foods')->where('id', '!=', $about)->value('id');
        $this->assertSame((int) $beta, (int) DB::table('bill_charges')->where('adjustment_id', $id)->value('bill_id'));
        $this->assertEquals(0, DB::table('bills')->where('charging_company', 'Alpha Foods')->value('charges_amount'));
    }

    public function test_logistics_cannot_take_an_approved_adjustment_off_a_bill(): void
    {
        $id = $this->request();
        $this->approve($id, 400);
        $this->trip(['status' => 'closed', 'delivery_date' => '2026-12-04', 'rate' => 1000]);
        $bill = Bill::generate(null, Carbon::parse('2026-12-06'))['bills'][0]['id'];
        $charge = (int) DB::table('bill_charges')->where('adjustment_id', $id)->value('id');

        $this->actingAs($this->logistics)->get(route('bills.show', $bill))->assertOk()->assertDontSee(route('bills.charges.destroy', [$bill, $charge]), false);
        $this->delete(route('bills.charges.destroy', [$bill, $charge]))->assertSessionHasErrors('bill');
        $this->assertDatabaseHas('bill_charges', ['id' => $charge, 'bill_id' => $bill]);
    }

    /* -------- Around it -------- */

    public function test_the_bill_page_offers_the_request_to_its_company_only(): void
    {
        $this->actingAs($this->trucker)->get(route('bills.show', $this->bill))->assertOk()->assertSee(route('adjustments.create', ['bill' => $this->bill]), false);
        $this->get(route('adjustments.create', ['bill' => $this->bill]))->assertOk()->assertSee('TST000001')->assertSee('2026-11-27 · ABC 1234');

        $this->actingAs($this->logistics)->get(route('bills.show', $this->bill))->assertOk()->assertDontSee(route('adjustments.create', ['bill' => $this->bill]), false);

        $id = $this->request();
        $this->actingAs($this->trucker)->get(route('bills.show', $this->bill))->assertOk()->assertSee('Adjustment requests')->assertSee(route('adjustments.show', $id), false);
    }

    public function test_approvers_are_told_in_the_work_queue_and_the_stickers_and_the_roles_page_has_the_new_permissions(): void
    {
        $this->request();

        $keys = fn (User $user) => array_column(ActionStickers::forUser($user), 'key');
        $this->assertContains('Adjustments.for_first', $keys($this->logistics));
        $this->assertNotContains('Adjustments.for_final', $keys($this->logistics));
        $this->assertNotContains('Adjustments.for_first', $keys($this->manager));
        $this->assertNotContains('Adjustments.for_first', $keys($this->trucker));

        $id = (int) DB::table('billing_adjustments')->value('id');
        $this->actingAs($this->logistics)->post(route('adjustments.first', $id), ['decision' => 'approve']);
        $this->assertContains('Adjustments.for_final', $keys($this->manager));
        $this->assertNotContains('Adjustments.for_first', $keys($this->logistics));

        $this->assertContains('request adjustments', Role::PERMISSIONS);
        $this->assertContains('view adjustments', Role::PERMISSIONS);
        $this->assertContains('view adjustments', Role::NOT_FOR_TRUCKERS);
        $this->assertTrue(Role::findByName(Role::TRUCKER)->hasPermissionTo('request adjustments'));
        $this->assertFalse(Role::findByName(Role::TRUCKER)->hasPermissionTo('view adjustments'));
    }

    public function test_the_settings_page_picks_the_adjustment_account(): void
    {
        Setting::set(Setting::ADJUSTMENT_GL_ACCOUNT, '');
        $this->assertNull(Setting::adjustmentGlAccount());

        $admin = $this->superAdmin();
        $account = $this->glAccount('Adjustments');
        $this->actingAs($admin)->get(route('settings.index'))->assertOk()->assertSee('adjustment_gl_account_id', false);
        $this->putJson(route('settings.update'), ['adjustment_gl_account_id' => $account])->assertOk();
        $this->assertSame('Adjustments', Setting::adjustmentGlAccount()->name);
        $this->putJson(route('settings.update'), ['adjustment_gl_account_id' => 999999])->assertUnprocessable()->assertJsonValidationErrors('adjustment_gl_account_id');
    }

    /* -------- Helpers -------- */

    private function account(string $role, ?int $truckerId = null): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['trucker_id' => $truckerId]);
        $user->assignRole($role);

        return $this->withRoleApprovals($user, $role);
    }

    private function input(array $with = []): array
    {
        return $with + ['bill_id' => $this->bill, 'type' => 'positive', 'amount' => '500', 'explanation' => 'The rate of one trip was lower than agreed.'];
    }

    // A request filed by the trucker, as it would be: returns its id.
    private function request(array $with = []): int
    {
        $this->actingAs($this->trucker)->post(route('adjustments.store'), $this->input($with))->assertSessionHasNoErrors();

        return (int) DB::table('billing_adjustments')->max('id');
    }

    // Both approvals, the final one with $amount.
    private function approve(int $id, float $amount): void
    {
        $this->actingAs($this->logistics)->post(route('adjustments.first', $id), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post(route('adjustments.final', $id), ['decision' => 'approve', 'amount' => $amount])->assertSessionHasNoErrors();
    }

    private function billFor(int $truckerId, string $number, string $status, ?string $company = null): int
    {
        return (int) DB::table('bills')->insertGetId([
            'number' => $number, 'trucker_id' => $truckerId, 'status' => $status, 'total' => 1000, 'charging_company' => $company,
            'period_start' => '2026-11-26', 'period_end' => '2026-11-29', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function otherCompany(): int
    {
        return (int) (DB::table('truckers')->where('code', 'OTH')->value('id') ?? DB::table('truckers')->insertGetId([
            'code' => 'OTH', 'company_name' => 'Other Trucking', 'bos_code' => '3000002',
            'vat_code_id' => $this->taxCodeId('VATINP-S'), 'wtax_code_id' => $this->taxCodeId('WC160'),
        ]));
    }

    private function otherTruck(): int
    {
        return (int) (DB::table('trucks')->where('plate_number', 'XYZ 9999')->value('id') ?? DB::table('trucks')->insertGetId([
            'plate_number' => 'XYZ 9999', 'trucker_id' => $this->otherCompany(), 'truck_type_id' => $this->truckTypeId('L300'),
        ]));
    }
}
