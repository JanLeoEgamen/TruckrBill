<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

// Truckers, Internal truckers, Trucks, Drivers and crew -> Import. What it shares with the price lists
// (reading a file, the window) is tested in RateImportTest.
class ListImportTest extends TestCase
{
    use RefreshDatabase;

    private const COMPANY = ['Code', 'Company name', 'Contact person'];

    private const DRIVER = ['Code', 'Name', 'Trucker', 'Role', 'Mobile'];

    private const TRUCK = ['Plate number', 'Trucker', 'Truck type', 'Usual driver', 'Capacity (boxes)'];

    private function company(string $code, string $name, string $fleet = 'Outside', array $more = []): int
    {
        return (int) DB::table('truckers')->insertGetId($more + ['code' => $code, 'company_name' => $name, 'fleet' => $fleet, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function type(string $name = 'ELF'): int
    {
        return (int) (DB::table('truck_types')->where('name', $name)->value('id')
            ?? DB::table('truck_types')->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]));
    }

    private function upload(string $sheet, array $headings, array $rows): UploadedFile
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->setTitle($sheet)->fromArray([$headings, ...$rows], null, 'A1', true);

        $path = tempnam(sys_get_temp_dir(), 'list');
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'list.xlsx', null, null, true);
    }

    private function send(string $type, UploadedFile $file, bool $preview = false)
    {
        return $this->actingAs($this->userWith('edit masterlists'))
            ->post(route($type . '.import'), ['file' => $file, 'preview' => $preview ? '1' : '0'], ['Accept' => 'application/json']);
    }

    public function test_every_list_has_the_button_for_someone_who_may_edit_and_refuses_the_others(): void
    {
        foreach (['truckers', 'internal-truckers', 'trucks', 'drivers'] as $type) {
            $this->actingAs($this->userWith('view masterlists'));
            $this->get(route($type . '.import.template'))->assertForbidden();
            $this->post(route($type . '.import'))->assertForbidden();
            $this->get(route($type . '.index'))->assertOk()->assertDontSee('id="import-records"', false);

            $this->actingAs($this->userWith('view masterlists', 'edit masterlists'))
                ->get(route($type . '.index'))->assertOk()->assertSee('id="import-records"', false);
            $this->get(route($type . '.import.template'))->assertOk()->assertDownload($type . '-template.xlsx');
        }
    }

    public function test_our_own_fleet_is_imported_company_then_crew_then_trucks(): void
    {
        $type = $this->type();

        $this->send('internal-truckers', $this->upload('Internal truckers', self::COMPANY, [['own', 'Own Fleet', 'Ana']]))
            ->assertOk()->assertJsonPath('message', '1 internal trucker added.');
        $company = DB::table('truckers')->where('code', 'OWN')->first();
        $this->assertSame(['Own Fleet', 'Internal', 'Ana'], [$company->company_name, $company->fleet, $company->contact_name]);

        $this->send('drivers', $this->upload('Drivers and crew', self::DRIVER, [['d1', 'Juan Cruz', 'own fleet', 'driver', '09171234567']]))
            ->assertOk()->assertJsonPath('message', '1 driver added.');
        $driver = DB::table('drivers')->where('code', 'D1')->first();
        $this->assertSame([(int) $company->id, 'Driver', '09171234567'], [(int) $driver->trucker_id, $driver->role, $driver->mobile]);

        $this->send('trucks', $this->upload('Trucks', self::TRUCK, [['nab 5678', 'OWN', 'elf', 'Juan Cruz', 120]]))
            ->assertOk()->assertJsonPath('message', '1 truck added.');
        $truck = DB::table('trucks')->where('plate_number', 'NAB 5678')->first();
        $this->assertSame(
            [(int) $company->id, $type, (int) $driver->id, 120],
            [(int) $truck->trucker_id, (int) $truck->truck_type_id, (int) $truck->driver_id, (int) $truck->capacity_box],
        );
    }

    public function test_an_empty_cell_keeps_what_is_there_and_the_check_saves_nothing(): void
    {
        $this->company('AAA', 'Alpha', 'Outside', ['contact_name' => 'Ana', 'address' => 'Old street']);
        $this->company('BBB', 'Bravo');
        $file = fn () => $this->upload('Truckers', self::COMPANY, [['AAA', 'Alpha Movers', ''], ['BBB', 'Bravo', '']]);

        $this->send('truckers', $file(), true)->assertOk()
            ->assertJsonPath('message', '1 trucker to change. 1 trucker unchanged.')
            ->assertJsonPath('details.0', ['AAA · Alpha Movers', 'Company name: Alpha → Alpha Movers']);
        $this->assertSame('Alpha', DB::table('truckers')->where('code', 'AAA')->value('company_name'));

        $this->send('truckers', $file())->assertOk()->assertJsonPath('message', '1 trucker changed. 1 trucker unchanged.');

        $alpha = DB::table('truckers')->where('code', 'AAA')->first();
        $this->assertSame(['Alpha Movers', 'Ana', 'Old street', 'Outside'], [$alpha->company_name, $alpha->contact_name, $alpha->address, $alpha->fleet]);
        $this->assertSame(2, DB::table('truckers')->count());
    }

    public function test_bad_rows_store_nothing(): void
    {
        $this->company('AAA', 'Alpha');
        $this->company('GONE', 'Gone', 'Internal', ['deleted_at' => now()]);

        $response = $this->send('internal-truckers', $this->upload('Internal truckers', self::COMPANY, [
            ['NEW', 'New Own', ''],
            ['AAA', 'Alpha', ''],
            ['GONE', 'Gone', ''],
            ['BAD CODE', '', ''],
            ['NEW', 'Another name', ''],
        ]))->assertStatus(422);

        $errors = implode("\n", $response->json('errors.file'));

        $this->assertStringContainsString('Row 3: AAA is on the other truckers page.', $errors);
        $this->assertStringContainsString('Row 4: GONE was deleted', $errors);
        $this->assertStringContainsString('Row 5: Company name is required.', $errors);
        $this->assertStringContainsString('Code', $errors);
        $this->assertStringContainsString('Row 6: row 2 is the same internal trucker, filled in differently.', $errors);
        $this->assertSame(2, DB::table('truckers')->count());
    }

    public function test_a_name_two_drivers_share_is_settled_by_the_truck_company_or_the_code(): void
    {
        $type = $this->type();
        $alpha = $this->company('AAA', 'Alpha');
        $bravo = $this->company('BBB', 'Bravo');
        $driver = fn (string $code, int $company) => (int) DB::table('drivers')->insertGetId(['code' => $code, 'name' => 'Juan', 'trucker_id' => $company, 'role' => 'Driver']);
        $first = $driver('D1', $alpha);
        $second = $driver('D2', $bravo);
        $third = $driver('D3', $bravo);

        $this->send('trucks', $this->upload('Trucks', self::TRUCK, [['AAA 1', 'Alpha', 'ELF', 'Juan', '']]))->assertOk();
        $this->assertSame($first, (int) DB::table('trucks')->where('plate_number', 'AAA 1')->value('driver_id'));

        $this->send('trucks', $this->upload('Trucks', self::TRUCK, [['BBB 1', 'Bravo', 'ELF', 'Juan', ''], ['BBB 2', 'Nobody', 'ELF', 'D3', '']]))
            ->assertStatus(422)->assertJsonPath('errors.file', [
                'Row 2: Usual driver: more than one is "Juan"; type the code instead.',
                'Row 3: Trucker: "Nobody" is not on the list.',
            ]);

        $this->send('trucks', $this->upload('Trucks', self::TRUCK, [['BBB 1', 'Bravo', 'ELF', 'D3', '']]))->assertOk();
        $this->assertSame($third, (int) DB::table('trucks')->where('plate_number', 'BBB 1')->value('driver_id'));
        $this->assertNotSame($second, $third);
        $this->assertSame($type, (int) DB::table('trucks')->where('plate_number', 'BBB 1')->value('truck_type_id'));
    }

    public function test_a_downloaded_list_goes_back_unchanged(): void
    {
        $type = $this->type();
        // Values today's form would refuse are still sent back as they are.
        $company = $this->company('A-1', 'Alpha', 'Outside', ['contact_email' => 'not an email']);
        $driver = (int) DB::table('drivers')->insertGetId(['code' => 'D1', 'name' => 'Juan', 'trucker_id' => $company, 'role' => 'Driver', 'mobile' => '0917']);
        DB::table('trucks')->insert(['plate_number' => 'ABC 1', 'trucker_id' => $company, 'truck_type_id' => $type, 'driver_id' => $driver, 'capacity_box' => 90]);

        foreach (['truckers' => '1 trucker', 'drivers' => '1 driver', 'trucks' => '1 truck'] as $list => $records) {
            $response = $this->actingAs($this->userWith('edit masterlists'))->get(route($list . '.import.template', ['current' => 1]))
                ->assertOk()->assertDownload($list . '.xlsx');

            $path = tempnam(sys_get_temp_dir(), 'list');
            file_put_contents($path, $response->streamedContent());

            $this->send($list, new UploadedFile($path, $list . '.xlsx', null, null, true))
                ->assertOk()->assertJsonPath('message', 'Nothing to import. ' . $records . ' unchanged.');
        }
    }
}
