<?php

namespace Tests\Feature;

use App\Models\StopDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

class StopDocumentTest extends TestCase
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
        $this->tripId = $this->trip(['status' => 'dispatched']);
        $this->stopId = (int) DB::table('trip_stops')->insertGetId([
            'trip_id' => $this->tripId, 'store_id' => DB::table('stores')->where('code', '100')->value('id'),
            'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04',
        ]);
    }

    private function upload(?UploadedFile $file = null)
    {
        return $this->postJson(route('trips.stops.documents.store', [$this->tripId, $this->stopId]), [
            'document' => $file ?? UploadedFile::fake()->create('receipt.pdf', 100, 'application/pdf'),
        ]);
    }

    public function test_several_files_are_added_listed_opened_and_removed(): void
    {
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));

        $this->upload()->assertOk()->assertJson(['message' => 'File added.']);
        $this->upload(UploadedFile::fake()->image('goods.jpg'))->assertOk();

        $files = DB::table(StopDocument::TABLE)->orderBy('id')->get();
        $this->assertSame(['receipt.pdf', 'goods.jpg'], $files->pluck('name')->all());
        Storage::disk('local')->assertExists($files->pluck('path')->all());

        $this->get(route('trips.show', $this->tripId))->assertOk()->assertSee('receipt.pdf')->assertSee('goods.jpg');
        $this->get(route('trips.stops.documents.index', [$this->tripId, $this->stopId]))->assertOk()->assertSee('goods.jpg');
        $this->get(route('trips.stops.documents.show', [$this->tripId, $this->stopId, $files[0]->id]))
            ->assertOk()->assertHeader('Content-Disposition', 'inline; filename=receipt.pdf');
        // The Download button of the Files and note window asks for it as an attachment.
        $this->get(route('trips.stops.documents.show', [$this->tripId, $this->stopId, $files[0]->id, 'download' => 1]))
            ->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=receipt.pdf');

        $this->deleteJson(route('trips.stops.documents.destroy', [$this->tripId, $this->stopId, $files[0]->id]))->assertOk();
        Storage::disk('local')->assertMissing($files[0]->path);
        $this->assertSame(1, StopDocument::count($this->stopId));
    }

    public function test_only_pictures_and_pdfs_up_to_the_limit_are_taken(): void
    {
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));

        $this->upload(UploadedFile::fake()->create('run.php', 1, 'text/x-php'))->assertStatus(422);
        $this->upload(UploadedFile::fake()->create('big.pdf', 9000, 'application/pdf'))->assertStatus(422);

        for ($i = 0; $i < StopDocument::MAX; $i++) {
            $this->upload()->assertOk();
        }

        $this->upload()->assertStatus(422);
        $this->assertCount(StopDocument::MAX, Storage::disk('local')->files('stop-documents'));
    }

    public function test_files_are_added_and_removed_only_once_the_trip_is_confirmed(): void
    {
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));
        $this->upload()->assertOk();
        $id = (int) DB::table(StopDocument::TABLE)->value('id');
        $remove = route('trips.stops.documents.destroy', [$this->tripId, $this->stopId, $id]);

        foreach (['pending', 'declined', 'cancelled'] as $status) {
            DB::table('trips')->where('id', $this->tripId)->update(['status' => $status]);

            $this->upload()->assertStatus(422);
            $this->deleteJson($remove)->assertStatus(422);
            // Still there to read.
            $this->get(route('trips.show', $this->tripId))->assertOk()->assertSee('receipt.pdf')->assertDontSee('data-document-input', false);
        }

        foreach (StopDocument::TRIP_STATUSES as $status) {
            DB::table('trips')->where('id', $this->tripId)->update(['status' => $status]);

            $this->upload()->assertOk();

            // The Add files button is only there once the truck has left: before that nothing is delivered.
            $page = $this->get(route('trips.show', $this->tripId))->assertOk();
            $status === 'confirmed' ? $page->assertDontSee('data-document-input', false) : $page->assertSee('data-document-input', false);
        }

        $this->assertCount(4, Storage::disk('local')->files('stop-documents'));
    }

    public function test_seeing_a_trip_is_not_enough_to_change_its_files(): void
    {
        $this->actingAs($this->userWith('view trips'));
        DB::table(StopDocument::TABLE)->insert(['trip_stop_id' => $this->stopId, 'path' => 'stop-documents/a.pdf', 'name' => 'a.pdf']);
        $id = (int) DB::table(StopDocument::TABLE)->value('id');

        $this->upload()->assertForbidden();
        $this->deleteJson(route('trips.stops.documents.destroy', [$this->tripId, $this->stopId, $id]))->assertForbidden();

        $this->actingAs($this->userWith())->get(route('trips.stops.documents.index', [$this->tripId, $this->stopId]))->assertForbidden();
        $this->get(route('trips.stops.documents.show', [$this->tripId, $this->stopId, $id]))->assertForbidden();
    }

    public function test_another_company_and_another_trip_reach_nothing(): void
    {
        $other = $this->userWith('confirm trips');
        $other->forceFill(['trucker_id' => DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking'])])->save();

        $this->actingAs($other)->get(route('trips.stops.documents.index', [$this->tripId, $this->stopId]))->assertNotFound();

        $elsewhere = $this->trip(['delivery_date' => '2026-12-05']);
        $this->actingAs($this->userWith('view trips', 'dispatch trips'))
            ->get(route('trips.stops.documents.index', [$elsewhere, $this->stopId]))->assertNotFound();
    }

    public function test_on_a_billed_trip_only_logistics_removes_a_file(): void
    {
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));
        $this->upload()->assertOk();
        $id = (int) DB::table(StopDocument::TABLE)->value('id');
        $this->bill();

        $this->deleteJson(route('trips.stops.documents.destroy', [$this->tripId, $this->stopId, $id]))->assertStatus(422);

        $this->actingAs($this->userWith('view trips', 'manage trips'))
            ->deleteJson(route('trips.stops.documents.destroy', [$this->tripId, $this->stopId, $id]))->assertOk();
    }

    public function test_the_bill_shows_the_files_and_serves_them_without_the_trip_permissions(): void
    {
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));
        $this->upload()->assertOk();
        $id = (int) DB::table(StopDocument::TABLE)->value('id');
        $this->bill();
        $billId = (int) DB::table('bills')->value('id');

        $this->actingAs($this->userWith('view bills'));
        $this->get(route('bills.show', $billId))->assertOk()->assertSee('receipt.pdf')->assertSee('Taguig Store');
        $this->get(route('bills.documents.show', [$billId, $id]))->assertOk();

        // Not a file of this bill's trips, once the trip is off it.
        DB::table('trips')->where('id', $this->tripId)->update(['bill_id' => null]);
        $this->get(route('bills.documents.show', [$billId, $id]))->assertNotFound();

        $this->actingAs($this->userWith('view trips'))->get(route('bills.documents.show', [$billId, $id]))->assertForbidden();
    }

    public function test_a_trucker_reaches_no_file_of_another_companys_bill(): void
    {
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));
        $this->upload()->assertOk();
        $this->bill();
        $other = $this->userWith('confirm bills');
        $other->forceFill(['trucker_id' => DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking'])])->save();

        $this->actingAs($other)
            ->get(route('bills.documents.show', [DB::table('bills')->value('id'), DB::table(StopDocument::TABLE)->value('id')]))
            ->assertNotFound();
    }

    // Puts the trip on a bill.
    private function bill(): void
    {
        $billId = DB::table('bills')->insertGetId([
            'number' => 'TST000001', 'trucker_id' => $this->truckerId, 'status' => 'closed',
            'period_start' => '2026-12-03', 'period_end' => '2026-12-06',
        ]);
        DB::table('trips')->where('id', $this->tripId)->update(['bill_id' => $billId, 'status' => 'closed']);
    }
}
