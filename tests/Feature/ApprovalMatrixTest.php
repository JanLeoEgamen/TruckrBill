<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\Approvals;
use Database\Seeders\BusinessRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// The approval matrix: the named people who give each approval of a bill and of an incident report. It replaces six
// permissions of a role, so what matters is that a role no longer gives an approval, a person on a level does, a change
// takes effect at once, a Super Admin can always override, and nobody approves a bill they changed themselves.
class ApprovalMatrixTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);
        $this->makeTruckingData();
    }

    public function test_only_who_manages_approvals_opens_or_changes_the_matrix(): void
    {
        $plain = $this->userWith('view users');

        $this->actingAs($plain)->get(route('approvals.index'))->assertForbidden();
        $this->put(route('approvals.update', 'bill_first'), ['users' => [$plain->id]])->assertForbidden();

        $this->assertSame([], Approvals::assigned());
        $this->actingAs($this->userWith('manage approvals'))->get(route('approvals.index'))->assertOk()->assertSee('1st approval of a bill')->assertSee('Approve an incident report');
    }

    public function test_a_role_makes_a_person_eligible_but_only_the_matrix_makes_them_an_approver(): void
    {
        // Logistics holds the permission of the 1st approval by its role: that only says it MAY be picked.
        $logistics = User::factory()->create();
        $logistics->assignRole('Logistics');
        $bill = $this->bill('for_logistics');

        $this->assertTrue($logistics->fresh()->can('bill-first approvals'), 'Eligible by its role.');
        $this->assertFalse($logistics->fresh()->can('approve-first bills'), 'But not picked.');
        $this->actingAs($logistics)->post(route('bills.approve', $bill))->assertForbidden();

        $this->approving($logistics, 'bill_first');
        $this->actingAs($logistics->fresh())->post(route('bills.approve', $bill))->assertSessionHasNoErrors();
        $this->assertSame('for_manager', DB::table('bills')->where('id', $bill)->value('status'));

        // The 2nd level is someone else's: this person cannot give it.
        $this->post(route('bills.final-approve', $bill))->assertForbidden();
    }

    public function test_a_person_with_no_role_can_approve_with_both_keys_given_straight(): void
    {
        $person = User::factory()->create();
        $bill = $this->bill('for_manager');
        $this->approving($person, 'bill_final');

        $this->actingAs($person->fresh())->get(route('bills.show', $bill))->assertOk();
        $this->post(route('bills.final-approve', $bill))->assertSessionHasNoErrors();
        $this->assertSame('for_check', DB::table('bills')->where('id', $bill)->value('status'));
    }

    public function test_a_change_in_the_matrix_applies_at_once_to_a_bill_already_waiting(): void
    {
        $ana = User::factory()->create();
        $carla = $this->mayApprove(User::factory()->create(), 'bill_final');
        $admin = $this->superAdmin();
        $bill = $this->bill('for_manager');
        $this->approving($ana, 'bill_final');

        $this->actingAs($admin)->put(route('approvals.update', 'bill_final'), ['users' => [$carla->id]])->assertRedirect(route('approvals.index'));

        $this->actingAs($ana->fresh())->post(route('bills.final-approve', $bill))->assertForbidden();
        $this->actingAs($carla->fresh())->post(route('bills.final-approve', $bill))->assertSessionHasNoErrors();
        $this->assertSame('for_check', DB::table('bills')->where('id', $bill)->value('status'));
        $this->assertSame($admin->id, (int) DB::table('approval_assignments')->where('level', 'bill_final')->value('created_by'));
    }

    public function test_a_super_admin_can_give_any_approval_without_being_on_a_list(): void
    {
        $bill = $this->bill('for_logistics');

        $this->actingAs($this->superAdmin())->post(route('bills.approve', $bill))->assertSessionHasNoErrors();
        $this->assertSame('for_manager', DB::table('bills')->where('id', $bill)->value('status'));
        $this->assertSame([], Approvals::holders('approve-first bills'), 'The override is not on the list, so it is not told about the work.');
    }

    public function test_who_does_not_give_a_level_cannot_change_who_does(): void
    {
        $manager = $this->approving($this->userWith('manage approvals'), 'bill_final');
        $other = $this->mayApprove(User::factory()->create(), 'bill_final', 'bill_first');

        $this->actingAs($manager)->put(route('approvals.update', 'bill_first'), ['users' => [$other->id]])->assertForbidden();
        $this->put(route('approvals.update', 'bill_final'), ['users' => [$other->id]])->assertRedirect();
        $this->put(route('approvals.update', 'no_such_level'), ['users' => []])->assertNotFound();

        $this->assertSame([$other->id], Approvals::assigned()['bill_final']);
        $this->assertArrayNotHasKey('bill_first', Approvals::assigned());
    }

    public function test_only_eligible_staff_can_be_picked(): void
    {
        $eligible = $this->mayApprove(User::factory()->create(), 'bill_check');
        $noPermission = User::factory()->create();
        $noView = User::factory()->create();
        $noView->givePermissionTo('bill-check approvals');
        $company = $this->mayApprove(User::factory()->create(), 'bill_check');
        DB::table('users')->where('id', $company->id)->update(['trucker_id' => $this->truckerId]);
        $gone = $this->mayApprove(User::factory()->create(), 'bill_check');
        $gone->delete();

        $this->actingAs($this->superAdmin())->put(route('approvals.update', 'bill_check'), [
            'users' => [$eligible->id, $noPermission->id, $noView->id, $company->id, $gone->id, 999999],
        ])->assertRedirect();

        $this->assertSame([$eligible->id], Approvals::assigned()['bill_check'], 'No permission, no view permission, a company account, a deleted one or an unknown id.');
    }

    public function test_the_page_offers_only_the_eligible_and_says_when_nobody_is(): void
    {
        $eligible = $this->mayApprove(User::factory()->create(['first_name' => 'Elena', 'last_name' => 'Eligible']), 'incident_charge');
        User::factory()->create(['first_name' => 'Nora', 'last_name' => 'Nopermission']);

        // Not a Super Admin (who holds every permission and so is eligible everywhere): someone who only manages the matrix.
        $page = $this->actingAs($this->userWith('manage approvals'))->get(route('approvals.index'))->assertOk();
        $page->assertSee('Elena Eligible')->assertDontSee('Nora Nopermission');
        $page->assertSee('Nobody can be picked yet: nobody holds both bill-first approvals', false);
        $this->assertSame([$eligible->id], Approvals::eligible()['incident_charge']);
    }

    public function test_a_person_who_loses_the_permission_stops_approving_at_once(): void
    {
        $person = $this->approving($this->userWith('view work-queue'), 'bill_first');
        $other = $this->approving(User::factory()->create(), 'bill_first');
        $bill = $this->bill('for_logistics');
        $this->assertTrue($person->can('approve-first bills'));

        // Taking the permission away: still on the list, no longer an approver, not told, said on the page.
        $person->revokePermissionTo('bill-first approvals');

        $this->assertFalse($person->fresh()->can('approve-first bills'));
        $this->actingAs($person->fresh())->post(route('bills.approve', $bill))->assertForbidden();
        $this->assertContains($person->id, Approvals::assigned()['bill_first']);
        $this->assertSame([$other->id], Approvals::holders('approve-first bills'));
        $this->actingAs($this->superAdmin())->get(route('approvals.index'))->assertOk()->assertSee('data-approvals-lost', false);

        // The same when the permission to see the bills goes.
        $this->mayApprove($person, 'bill_first');
        $this->assertTrue($person->fresh()->can('approve-first bills'), 'Given back: approving again without being picked again.');
        $person->revokePermissionTo('view bills');
        $this->assertFalse($person->fresh()->can('approve-first bills'));

        // Saving the page drops the person who can no longer approve.
        $this->actingAs($this->superAdmin())->put(route('approvals.update', 'bill_first'), ['users' => [$other->id]])->assertRedirect();
        $this->assertSame([$other->id], Approvals::assigned()['bill_first']);
    }

    public function test_a_level_whose_only_person_lost_the_permission_counts_as_empty(): void
    {
        $person = $this->approving($this->userWith('view work-queue'), 'bill_check');
        $this->assertNotContains('bill_check', Approvals::emptyLevels());

        $person->revokePermissionTo('bill-check approvals');

        $this->assertContains('bill_check', Approvals::emptyLevels(), 'The warnings and the fallback notification treat it as nobody.');
        $this->assertSame([], Approvals::holders('check bills'));
    }
    public function test_a_deleted_account_stops_giving_its_approval(): void
    {
        $person = $this->approving(User::factory()->create(), 'bill_first');
        $this->assertTrue($person->can('approve-first bills'));

        $person->delete();

        $this->assertSame([], Approvals::holders('approve-first bills'));
    }

    public function test_whoever_changed_a_bill_cannot_approve_it_but_another_approver_can(): void
    {
        $editor = $this->approving($this->userWith('adjust bills', 'view bills'), 'bill_first');
        $other = $this->approving(User::factory()->create(), 'bill_first');
        $bill = $this->bill('for_logistics');
        DB::table('bill_events')->insert(['bill_id' => $bill, 'user_id' => $editor->id, 'action' => 'Rate changed', 'status' => 'returned', 'remarks' => 'x', 'created_at' => now()]);

        // No button, and the server refuses the post, for the approval and for a disapproval at this stage.
        $this->actingAs($editor)->get(route('bills.show', $bill))->assertOk()->assertDontSee(route('bills.approve', $bill))->assertDontSee(route('bills.disapprove', $bill));
        $this->post(route('bills.approve', $bill))->assertSessionHasErrors('bill');
        $this->post(route('bills.disapprove', $bill), ['reason' => 'No'])->assertSessionHasErrors('bill');
        $this->assertSame('for_logistics', DB::table('bills')->where('id', $bill)->value('status'));

        $this->actingAs($other)->post(route('bills.approve', $bill))->assertSessionHasNoErrors();
        $this->assertSame('for_manager', DB::table('bills')->where('id', $bill)->value('status'));
    }

    public function test_a_charge_does_not_stop_a_manager_from_approving_the_bill_it_lands_on(): void
    {
        $manager = $this->approving(User::factory()->create(), 'bill_final');
        $bill = $this->bill('for_manager');
        DB::table('bill_events')->insert(['bill_id' => $bill, 'user_id' => $manager->id, 'action' => 'Charge added', 'status' => 'for_manager', 'remarks' => 'x', 'created_at' => now()]);

        $this->actingAs($manager)->post(route('bills.final-approve', $bill))->assertSessionHasNoErrors();
        $this->assertSame('for_check', DB::table('bills')->where('id', $bill)->value('status'));
    }

    public function test_the_people_of_a_level_are_told_when_a_bill_waits_for_them(): void
    {
        $first = $this->approving(User::factory()->create(), 'bill_first');
        $second = $this->approving(User::factory()->create(), 'bill_final');
        $outsider = User::factory()->create();
        $logistics = User::factory()->create();
        $logistics->assignRole('Logistics');
        $bill = $this->bill('waiting_trucker');

        $trucker = $this->userWith('confirm bills');
        DB::table('users')->where('id', $trucker->id)->update(['trucker_id' => $this->truckerId]);
        $this->actingAs($trucker->fresh())->post(route('bills.confirm', $bill))->assertSessionHasNoErrors();

        $types = fn (User $user) => DB::table('user_notifications')->where('user_id', $user->id)->pluck('type')->all();
        $this->assertSame(['bill_for_logistics'], $types($first));
        $this->assertSame([], $types($second));
        $this->assertSame([], $types($outsider));
        $this->assertSame([], $types($logistics), 'The role alone is not a reason to be told.');
    }

    public function test_a_bill_the_person_changed_is_not_counted_or_marked_as_their_turn(): void
    {
        $editor = $this->approving($this->userWith('adjust bills', 'view bills', 'view work-queue'), 'bill_first');
        $other = $this->approving($this->userWith('view bills', 'view work-queue'), 'bill_first');
        $mine = $this->bill('for_logistics');
        $this->bill('for_logistics');
        DB::table('bill_events')->insert(['bill_id' => $mine, 'user_id' => $editor->id, 'action' => 'Rate changed', 'status' => 'returned', 'remarks' => 'x', 'created_at' => now()]);

        $count = fn (User $user) => collect(\App\Support\Dashboard\WorkQueue::forUser($user)['lines'] ?? [])->firstWhere('status', 'for_logistics')['count'] ?? 0;
        $this->assertSame(1, $count($editor), 'The bill they changed is not theirs to approve.');
        $this->assertSame(2, $count($other));

        // The list marks "Your turn" on the bill of the other person only.
        $page = fn (User $user) => substr_count($this->actingAs($user)->get(route('bills.index'))->assertOk()->getContent(), 'Your turn');
        $this->assertSame(1, $page($editor));
        $this->assertSame(2, $page($other));

        // A bill at a stage that is not an approval is unchanged: the person who fixed a returned bill still sees it.
        $returned = $this->bill('returned');
        DB::table('bill_events')->insert(['bill_id' => $returned, 'user_id' => $editor->id, 'action' => 'Rate changed', 'status' => 'returned', 'remarks' => 'x', 'created_at' => now()]);
        $this->assertSame(1, collect(\App\Support\Dashboard\WorkQueue::forUser($editor)['lines'])->firstWhere('status', 'returned')['count']);
    }

    public function test_an_approval_nobody_is_picked_for_goes_to_whoever_manages_the_matrix(): void
    {
        $manager = $this->userWith('manage approvals');
        $nobody = $this->userWith('view bills');
        $trucker = $this->userWith('confirm bills');
        DB::table('users')->where('id', $trucker->id)->update(['trucker_id' => $this->truckerId]);
        $bill = $this->bill('waiting_trucker');

        $this->actingAs($trucker->fresh())->post(route('bills.confirm', $bill))->assertSessionHasNoErrors();

        $rows = DB::table('user_notifications')->where('user_id', $manager->id)->get();
        $this->assertCount(1, $rows);
        $this->assertStringStartsWith('Nobody is set to give this approval: Bill', $rows[0]->title);
        $this->assertSame(route('approvals.index', [], false), $rows[0]->url);
        $this->assertSame(0, DB::table('user_notifications')->where('user_id', $nobody->id)->count());
    }

    public function test_an_empty_level_is_said_on_the_matrix_page_and_on_the_bills_and_incidents_lists(): void
    {
        $manager = $this->userWith('manage approvals', 'view bills', 'view incidents');
        $person = $this->mayApprove(User::factory()->create(), 'bill_first', 'bill_final', 'bill_check');

        $this->actingAs($manager)->get(route('bills.index'))->assertOk()->assertSee('Nobody is picked for:')->assertSee('1st approval of a bill');
        $this->get(route('incidents.index'))->assertOk()->assertSee('Nobody is picked for:')->assertSee('Validate an incident report');

        // A person who does not edit the matrix is not bothered by it.
        $this->actingAs($this->userWith('view bills'))->get(route('bills.index'))->assertOk()->assertDontSee('Nobody is picked for:');

        // Filling the bill levels takes the bills banner away, the incident one stays.
        $super = $this->superAdmin();
        foreach (['bill_first', 'bill_final', 'bill_check'] as $level) {
            $this->actingAs($super)->put(route('approvals.update', $level), ['users' => [$person->id]])->assertSessionHas('success', "Saved: " . Approvals::LEVELS[$level]['label'] . '.');
        }
        $this->actingAs($manager)->get(route('bills.index'))->assertOk()->assertDontSee('Nobody is picked for:');
        $this->get(route('incidents.index'))->assertOk()->assertSee('Nobody is picked for:');

        // Emptying a level is said when it is saved.
        $this->actingAs($super)->put(route('approvals.update', 'bill_first'), ['users' => []])
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'Nobody is picked, so only a Super Admin can give it'));
    }

    public function test_the_approval_permissions_are_on_the_roles_page_and_the_abilities_are_not(): void
    {
        foreach (['approve-first bills', 'approve-final bills', 'check bills', 'approve incidents', 'validate incidents', 'charge incidents'] as $name) {
            $this->assertNotContains($name, Role::PERMISSIONS);
            $this->assertDatabaseMissing('permissions', ['name' => $name]);
        }

        $this->assertContains('manage approvals', Role::PERMISSIONS);

        // What a role holds is eligibility, under names that cannot clash with the abilities above.
        foreach (array_keys(Approvals::LEVELS) as $level) {
            $this->assertContains(Approvals::permissionOf($level), Role::PERMISSIONS);
            $this->assertDatabaseHas('permissions', ['name' => Approvals::permissionOf($level)]);
        }

        foreach (['Logistics' => 'bill-first approvals', 'Manager' => 'bill-final approvals', 'Finance' => 'bill-check approvals', 'Depot Head' => 'incident-approve approvals'] as $role => $permission) {
            $this->assertTrue(Role::findByName($role)->hasPermissionTo($permission), "$role is eligible");
        }
        $this->actingAs($this->superAdmin())->get(route('roles.index'))->assertOk();
        $this->get(route('dashboard'))->assertOk()->assertSee(route('approvals.index'));
        $this->actingAs($this->userWith('view users'))->get(route('dashboard'))->assertOk()->assertDontSee(route('approvals.index'));
    }

    public function test_the_migration_puts_today_s_holders_on_the_levels_and_drops_the_permissions(): void
    {
        // The database as it was: the six names were permissions of roles, one also given straight to a person.
        foreach (['approve-first bills', 'approve-final bills', 'approve incidents', 'validate incidents', 'charge incidents'] as $name) {
            \Spatie\Permission\Models\Permission::findOrCreate($name);
        }
        DB::table('approval_assignments')->delete();

        \Spatie\Permission\Models\Role::findByName('Logistics')->givePermissionTo('approve-first bills', 'validate incidents');
        \Spatie\Permission\Models\Role::findByName('Manager')->givePermissionTo('approve-final bills', 'charge incidents');
        \Spatie\Permission\Models\Role::findByName('Depot Head')->givePermissionTo('approve incidents');
        \Spatie\Permission\Models\Role::findByName('Finance')->givePermissionTo('process bills');

        $logistics = User::factory()->create()->assignRole('Logistics');
        $manager = User::factory()->create()->assignRole('Manager');
        $finance = User::factory()->create()->assignRole('Finance');
        $direct = User::factory()->create();
        $direct->givePermissionTo('approve-final bills');
        $admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);
        $left = User::factory()->create()->assignRole('Logistics');
        $left->delete();

        DB::table('permissions')->where('name', 'manage approvals')->delete();
        $migration = require database_path('migrations/2026_12_23_000005_create_approval_assignments_table.php');
        \Illuminate\Support\Facades\Schema::drop('approval_assignments');
        $migration->up();

        $at = fn (string $level) => DB::table('approval_assignments')->where('level', $level)->pluck('user_id')->sort()->values()->map(fn ($id) => (int) $id)->all();
        $this->assertSame([$logistics->id], $at('bill_first'));
        $this->assertEqualsCanonicalizing([$manager->id, $direct->id], $at('bill_final'), 'By its role and straight to the person.');
        $this->assertSame([$finance->id], $at('bill_check'));
        $this->assertSame([$logistics->id], $at('incident_validate'));
        $this->assertSame([$manager->id], $at('incident_charge'));
        $this->assertSame([], $at('incident_approve'), 'No account held it yet.');
        $this->assertNotContains($admin->id, array_merge($at('bill_first'), $at('bill_final')), 'A Super Admin needs no line.');

        foreach (['approve-first bills', 'approve-final bills', 'approve incidents', 'validate incidents', 'charge incidents'] as $name) {
            $this->assertDatabaseMissing('permissions', ['name' => $name]);
        }

        $this->assertDatabaseHas('permissions', ['name' => 'process bills']);
        $this->assertTrue(Role::findByName(Role::SUPER_ADMIN)->hasPermissionTo('manage approvals'));
    }

    public function test_the_permissions_migration_keeps_every_picked_person_approving(): void
    {
        // A database from before the permissions came back: the matrix filled, the eight permissions not there.
        $names = array_map(fn ($level) => Approvals::permissionOf($level), array_keys(Approvals::LEVELS));
        DB::table('permissions')->whereIn('name', $names)->delete();
        DB::table('approval_assignments')->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $logistics = User::factory()->create()->assignRole('Logistics');
        $custom = User::factory()->create();
        $custom->givePermissionTo('view bills');
        $nobody = User::factory()->create();
        $this->pickedFor($logistics, 'bill_first');
        $this->pickedFor($custom, 'bill_first');
        $this->pickedFor($custom, 'incident_charge');

        (require database_path('migrations/2026_12_23_000007_add_approval_permissions.php'))->up();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($names as $name) {
            $this->assertDatabaseHas('permissions', ['name' => $name]);
        }

        // The job roles that did the work have it, a Super Admin has all, and the custom person was given it straight.
        $this->assertTrue(Role::findByName('Finance')->hasPermissionTo('bill-check approvals'));
        $this->assertTrue(Role::findByName('Depot Head')->hasPermissionTo('incident-approve approvals'));
        $this->assertFalse(Role::findByName('Finance')->hasPermissionTo('bill-first approvals'));
        $this->assertTrue(Role::findByName(Role::SUPER_ADMIN)->hasPermissionTo('adjustment-final approvals'));
        $this->assertTrue($custom->fresh()->hasDirectPermission('bill-first approvals'));
        $this->assertTrue($custom->fresh()->hasDirectPermission('incident-charge approvals'));
        $this->assertFalse($logistics->fresh()->hasDirectPermission('bill-first approvals'), 'Its role already carries it.');
        $this->assertFalse($nobody->fresh()->hasAnyPermission($names));

        $this->assertTrue($logistics->fresh()->can('approve-first bills'), 'Picked, and its role carries both permissions.');
        $this->assertContains($logistics->id, Approvals::effective()['bill_first']);
        $this->assertNotContains($custom->id, Approvals::effective()['incident_charge'], 'Picked and permitted, but it cannot see incidents: it is told on the page.');
    }
    private function bill(string $status): int
    {
        static $number = 0;

        return (int) DB::table('bills')->insertGetId([
            'number' => 'APR' . ++$number, 'trucker_id' => $this->truckerId, 'status' => $status, 'total' => 1000,
            'period_start' => '2026-11-26', 'period_end' => '2026-11-29', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
