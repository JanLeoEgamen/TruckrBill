<?php

namespace Tests\Feature;

use App\Models\StopDocument;
use App\Models\StopFileType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// System Configuration → Stop files: the named files a stop carries per sale type of its store, and the stop's side of it.
class StopFileTypeTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    private int $tripId;

    private int $stopId;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->makeTruckingData();
        DB::table('stores')->where('code', '100')->update(['sale_type' => 'Consignment']);
        $this->tripId = $this->trip(['status' => 'dispatched']);
        $this->stopId = (int) DB::table('trip_stops')->insertGetId([
            'trip_id' => $this->tripId, 'store_id' => DB::table('stores')->where('code', '100')->value('id'),
            'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04',
        ]);
    }

    private function type(string $sale, string $name, int $files = 1, bool $example = false): int
    {
        return StopFileType::create([
            'sale_type' => $sale, 'name' => $name, 'files' => $files,
            'example_path' => $example ? 'stop-file-examples/x.png' : null, 'example_name' => $example ? 'x.png' : null,
        ], 1);
    }

    private function upload(?int $typeId, string $name = 'receipt.pdf')
    {
        return $this->postJson(route('trips.stops.documents.store', [$this->tripId, $this->stopId]), array_filter([
            'document' => UploadedFile::fake()->create($name, 100, 'application/pdf'), 'file_type_id' => $typeId,
        ]));
    }

    public function test_the_page_and_its_actions_follow_the_settings_permissions(): void
    {
        $id = $this->type('Outright', 'Photo');

        $this->actingAs($this->userWith('view trips'))->get(route('stop-file-types.index'))->assertForbidden();
        $this->actingAs($this->userWith('view settings'))->get(route('stop-file-types.index'))->assertOk()->assertSee('Photo')->assertSee('Consignment');
        // Seeing the page is not editing it.
        $viewer = $this->userWith('view settings');
        $this->actingAs($viewer)->post(route('stop-file-types.store'), ['sale_type' => 'Outright', 'name' => 'X', 'files' => 1])->assertForbidden();
        $this->actingAs($viewer)->put(route('stop-file-types.update', $id), ['sale_type' => 'Outright', 'name' => 'X', 'files' => 1])->assertForbidden();
        $this->actingAs($viewer)->delete(route('stop-file-types.destroy', $id))->assertForbidden();
        $this->assertSame('Photo', DB::table('stop_file_types')->where('id', $id)->value('name'));
    }

    public function test_a_file_type_is_added_edited_and_removed_with_its_example(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'));

        $this->post(route('stop-file-types.store'), [
            'sale_type' => 'Consignment', 'name' => '  Delivery receipt ', 'files' => 2,
            'example' => UploadedFile::fake()->image('sample.png'),
        ])->assertSessionHasNoErrors()->assertRedirect(route('stop-file-types.index'));

        $type = DB::table('stop_file_types')->first();
        $this->assertSame(['Consignment', 'Delivery receipt', 2, 'sample.png'], [$type->sale_type, $type->name, (int) $type->files, $type->example_name]);
        Storage::disk('local')->assertExists($type->example_path);

        // Whoever works on trips reads the example; it is a private file, not a public link.
        $this->actingAs($this->userWith('view trips'))->get(route('stop-file-types.example', $type->id))->assertOk();
        $this->actingAs($this->userWith())->get(route('stop-file-types.example', $type->id))->assertForbidden();

        $this->actingAs($this->userWith('view settings', 'edit settings'));
        $this->put(route('stop-file-types.update', $type->id), ['sale_type' => 'Consignment', 'name' => 'Receipt', 'files' => 3, 'remove_example' => 1])
            ->assertSessionHasNoErrors();
        $changed = DB::table('stop_file_types')->first();
        $this->assertSame(['Receipt', 3, null], [$changed->name, (int) $changed->files, $changed->example_path]);
        Storage::disk('local')->assertMissing($type->example_path);

        $this->delete(route('stop-file-types.destroy', $type->id))->assertRedirect(route('stop-file-types.index'));
        $this->assertNotNull(DB::table('stop_file_types')->first()->deleted_at);
        $this->assertTrue(StopFileType::all()->isEmpty());
    }

    public function test_the_form_is_checked(): void
    {
        $this->type('Consignment', 'Photo');
        $this->actingAs($this->userWith('view settings', 'edit settings'));

        $this->post(route('stop-file-types.store'), ['sale_type' => 'Other', 'name' => 'A', 'files' => 1])->assertSessionHasErrors('sale_type');
        $this->post(route('stop-file-types.store'), ['sale_type' => 'Outright', 'name' => '', 'files' => 1])->assertSessionHasErrors('name');
        $this->post(route('stop-file-types.store'), ['sale_type' => 'Outright', 'name' => 'A', 'files' => 0])->assertSessionHasErrors('files');
        $this->post(route('stop-file-types.store'), ['sale_type' => 'Outright', 'name' => 'A', 'files' => 11])->assertSessionHasErrors('files');
        $this->post(route('stop-file-types.store'), ['sale_type' => 'Outright', 'name' => 'A', 'files' => 1, 'example' => UploadedFile::fake()->create('x.exe', 10)])->assertSessionHasErrors('example');
        // The same name twice on one sale type; another sale type may repeat it.
        $this->post(route('stop-file-types.store'), ['sale_type' => 'Consignment', 'name' => 'photo', 'files' => 1])->assertSessionHasErrors('name');
        $this->post(route('stop-file-types.store'), ['sale_type' => 'Outright', 'name' => 'Photo', 'files' => 1])->assertSessionHasNoErrors();
    }

    public function test_a_stop_takes_files_as_the_kinds_of_its_sale_type_up_to_their_number(): void
    {
        $receipt = $this->type('Consignment', 'Delivery receipt', 2);
        $photo = $this->type('Consignment', 'Photo');
        $outright = $this->type('Outright', 'Invoice');
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));

        // A kind must be one this store's sale type asks for.
        $this->upload($outright)->assertStatus(422)->assertJson(['message' => 'That kind of file is not asked for on this store.']);
        $this->upload(999)->assertStatus(422);

        $this->upload($receipt)->assertOk();
        $this->upload($receipt, 'two.pdf')->assertOk();
        $this->upload($receipt, 'three.pdf')->assertStatus(422)->assertJson(['message' => 'Delivery receipt takes up to 2 files. Remove one first.']);
        $this->upload($photo, 'goods.pdf')->assertOk();

        $this->assertSame([$receipt, $receipt, $photo], DB::table(StopDocument::TABLE)->orderBy('id')->pluck('file_type_id')->map(fn ($id) => (int) $id)->all());
        // The refused uploads left nothing on the disk.
        $this->assertCount(3, Storage::disk('local')->allFiles('stop-documents'));
    }

    public function test_a_file_of_no_kind_is_taken_but_never_counts_as_one(): void
    {
        $this->type('Consignment', 'Delivery receipt');
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));

        // A cancelled store's proof is any file: no kind, up to ten.
        for ($i = 0; $i < StopDocument::MAX; $i++) {
            $this->upload(null, 'any' . $i . '.pdf')->assertOk();
        }

        $this->upload(null, 'eleventh.pdf')->assertStatus(422);

        // Ten files of no kind do not make a served store complete, and do not use up the room of the named kind.
        $answers = ['results' => [$this->stopId => 'served']];
        $this->post(route('trips.close', $this->tripId), $answers)->assertSessionHasErrors('trip');
        $this->upload(StopFileType::all()->first()->id)->assertOk();
        $this->post(route('trips.close', $this->tripId), $answers)->assertSessionHasNoErrors();
    }

    public function test_a_store_with_no_kinds_set_keeps_the_old_way(): void
    {
        $this->type('Outright', 'Invoice');
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));

        // The store is Consignment and nothing is set for it: any file, no kind.
        $this->upload(null)->assertOk();
        $this->assertNull(DB::table(StopDocument::TABLE)->value('file_type_id'));
    }

    public function test_the_trip_page_shows_each_kind_with_its_count_and_example(): void
    {
        $receipt = $this->type('Consignment', 'Delivery receipt', 2, example: true);
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));
        $this->upload($receipt)->assertOk();

        $this->get(route('trips.show', $this->tripId))->assertOk()
            ->assertSee('Delivery receipt')->assertSee('1 of 2')->assertSee('View example')
            ->assertSee(route('stop-file-types.example', $receipt), false)->assertSee('data-docs-missing="1"', false);
        $this->get(route('trips.stops.documents.index', [$this->tripId, $this->stopId]))->assertOk()->assertSee('Delivery receipt');
    }

    public function test_a_served_store_needs_every_kind_in_full_before_the_trip_closes(): void
    {
        $receipt = $this->type('Consignment', 'Delivery receipt', 2);
        $photo = $this->type('Consignment', 'Photo');
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));
        $answers = ['results' => [$this->stopId => 'served']];

        // One file of anything used to be enough; now each kind must be complete, and the message says what is short.
        $this->upload($receipt)->assertOk();
        $this->post(route('trips.close', $this->tripId), $answers)->assertSessionHasErrors('trip');
        $this->assertStringContainsString('Taguig Store (Delivery receipt (1 of 2), Photo (0 of 1))', session('errors')->first('trip'));

        $this->upload($receipt, 'two.pdf')->assertOk();
        $this->upload($photo, 'goods.pdf')->assertOk();
        $this->post(route('trips.close', $this->tripId), $answers)->assertSessionHasNoErrors();
        $this->assertSame('closed', DB::table('trips')->where('id', $this->tripId)->value('status'));
    }

    // A file narrowed to a counter type and / or mother account.
    private function narrowed(string $sale, string $name, ?string $counter, ?string $mother, int $files = 1): int
    {
        return StopFileType::create([
            'sale_type' => $sale, 'name' => $name, 'files' => $files, 'counter_type' => $counter, 'is_mother_account' => $mother,
        ], 1);
    }

    public function test_a_file_can_be_asked_only_of_a_counter_type_and_mother_accounts(): void
    {
        $any = $this->narrowed('Consignment', 'Receipt', null, null);
        $forecounter = $this->narrowed('Consignment', 'Counter slip', 'Forecounter', null);
        $mother = $this->narrowed('Consignment', 'Mother form', 'Forecounter', 'Yes');
        $plain = $this->narrowed('Consignment', 'Plain form', null, 'No');
        $outright = $this->narrowed('Outright', 'Invoice', null, null);
        $names = fn (?string $sale, ?string $counter, ?string $mom) => StopFileType::forStore($sale, $counter, $mom)->pluck('name')->sort()->values()->all();

        $this->assertSame(['Counter slip', 'Mother form', 'Receipt'], $names('Consignment', 'Forecounter', 'Yes'));
        $this->assertSame(['Counter slip', 'Plain form', 'Receipt'], $names('CONSIGNMENT', 'forecounter', 'No'));
        // No counter type or mother account on the store: only what is not narrowed to one; no mother account is No.
        $this->assertSame(['Plain form', 'Receipt'], $names('Consignment', null, null));
        $this->assertSame(['Plain form', 'Receipt'], $names('Consignment', 'Autocounter', 'No'));
        $this->assertSame(['Invoice'], $names('Outright', 'Forecounter', 'Yes'));
        $this->assertSame([], $names('Other', 'Forecounter', 'Yes'));
        $this->assertNotSame([$any, $forecounter, $mother, $plain, $outright], []);
    }

    public function test_a_stop_takes_and_needs_only_the_files_of_its_store(): void
    {
        $forecounter = $this->narrowed('Consignment', 'Counter slip', 'Forecounter', 'Yes');
        $autocounter = $this->narrowed('Consignment', 'Auto slip', 'Autocounter', null);
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));
        $answers = ['results' => [$this->stopId => 'served']];

        // The store has no counter type yet: neither narrowed file is asked, so any file will do.
        $this->upload($forecounter)->assertStatus(422);

        DB::table('stores')->where('code', '100')->update(['counter_type' => 'Forecounter', 'is_mother_account' => 'Yes']);

        $this->upload($autocounter)->assertStatus(422)->assertJson(['message' => 'That kind of file is not asked for on this store.']);
        $this->post(route('trips.close', $this->tripId), $answers)->assertSessionHasErrors('trip');
        $this->assertStringContainsString('Taguig Store (Counter slip (0 of 1))', session('errors')->first('trip'));
        $this->upload($forecounter)->assertOk();
        $this->get(route('trips.show', $this->tripId))->assertOk()->assertSee('Counter slip')->assertDontSee('Auto slip');
        $this->post(route('trips.close', $this->tripId), $answers)->assertSessionHasNoErrors();
    }

    public function test_the_form_takes_a_counter_type_and_mother_account_and_the_same_name_may_repeat_for_other_stores(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'));
        $base = ['sale_type' => 'Outright', 'name' => 'Slip', 'files' => 1];

        $this->post(route('stop-file-types.store'), $base + ['counter_type' => 'Forecounter', 'is_mother_account' => 'Yes'])->assertSessionHasNoErrors();
        $row = DB::table('stop_file_types')->first();
        $this->assertSame(['Forecounter', 'Yes'], [$row->counter_type, $row->is_mother_account]);

        // The same stores twice is refused; other stores may take the name.
        $this->post(route('stop-file-types.store'), $base + ['counter_type' => 'Forecounter', 'is_mother_account' => 'Yes'])->assertSessionHasErrors('name');
        $this->post(route('stop-file-types.store'), $base + ['counter_type' => 'Autocounter', 'is_mother_account' => 'Yes'])->assertSessionHasNoErrors();
        $this->post(route('stop-file-types.store'), $base)->assertSessionHasNoErrors();
        $this->post(route('stop-file-types.store'), $base + ['counter_type' => 'Neither'])->assertSessionHasErrors('counter_type');
        $this->post(route('stop-file-types.store'), $base + ['is_mother_account' => 'Maybe'])->assertSessionHasErrors('is_mother_account');

        // Changing it back to "any" is an edit.
        $this->put(route('stop-file-types.update', $row->id), array_merge($base, ['name' => 'Slip 2', 'counter_type' => '', 'is_mother_account' => '']))->assertSessionHasNoErrors();
        $this->assertSame([null, null], [DB::table('stop_file_types')->find($row->id)->counter_type, DB::table('stop_file_types')->find($row->id)->is_mother_account]);

        $this->get(route('stop-file-types.index'))->assertOk()->assertSee('Autocounter, Mother account');
    }

    public function test_a_backload_needs_no_files_whatever_is_set(): void
    {
        $this->type('Consignment', 'Delivery receipt', 2);
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));

        $this->post(route('trips.close', $this->tripId), ['results' => [$this->stopId => 'backload']])->assertSessionHasNoErrors();
        $this->assertSame('closed', DB::table('trips')->where('id', $this->tripId)->value('status'));
    }

    public function test_a_removed_kind_leaves_its_files_and_they_keep_the_name_on_the_bill(): void
    {
        $receipt = $this->type('Consignment', 'Delivery receipt');
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));
        $this->upload($receipt)->assertOk();

        StopFileType::delete($receipt);

        $this->assertSame(1, DB::table(StopDocument::TABLE)->count());
        $this->assertSame('Delivery receipt', StopDocument::forTrips([$this->tripId])->get($this->tripId)->first()->type_name);
        // The file is now "other": still shown, still removable, and the store asks for nothing.
        $this->get(route('trips.stops.documents.index', [$this->tripId, $this->stopId]))->assertOk()->assertSee('receipt.pdf');
    }
}
