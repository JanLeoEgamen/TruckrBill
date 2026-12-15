<?php

namespace Tests\Feature;

use App\Console\Commands\ImportMasterData;
use App\Console\Commands\ImportSalaryMatrix;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

// `db:seed` loads the master data from the spreadsheets, when they are there.
class MasterlistSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'masterlist-' . uniqid();
        File::makeDirectory($this->folder);

        config(['seed.masterlist_folder' => $this->folder]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_a_seed_loads_the_master_data_from_the_spreadsheets(): void
    {
        $this->spreadsheets();

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('truckers', ['code' => 'ABC', 'company_name' => 'Abc Hauling']);
        // The sheet's tax codes (with its stray space) are linked to the Tax Codes.
        $this->assertSame(
            [DB::table('tax_codes')->where('code', 'VATINP-S')->value('id'), DB::table('tax_codes')->where('code', 'WC160')->value('id')],
            [DB::table('truckers')->value('vat_code_id'), DB::table('truckers')->value('wtax_code_id')],
        );
        $this->assertDatabaseHas('stores', ['code' => '1001', 'name' => 'Corner Store']);
    }

    public function test_a_truck_type_the_list_does_not_have_is_added_once(): void
    {
        $this->spreadsheets();

        $this->seed(DatabaseSeeder::class);

        // "Wing  Van" on the truck and "wing van" on the rate are one new type.
        $type = DB::table('truck_types')->where('name', 'WING VAN')->sole();
        $this->assertEquals($type->id, DB::table('trucks')->value('truck_type_id'));
        $this->assertEquals($type->id, DB::table('rates')->value('truck_type_id'));
        $this->assertSame(5, DB::table('truck_types')->count());
    }

    public function test_seeding_again_keeps_a_change_made_in_the_app(): void
    {
        $this->spreadsheets();
        $this->seed(DatabaseSeeder::class);
        DB::table('truckers')->where('code', 'ABC')->update(['company_name' => 'Abc Logistics']);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(['Abc Logistics'], DB::table('truckers')->pluck('company_name')->all());
    }

    public function test_a_seed_loads_the_salary_matrix_and_keeps_a_change_made_in_the_app(): void
    {
        $this->spreadsheets();
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('salary_rates', 0);

        // Added later: a database seeded before gets it on the next seed.
        $this->salaryMatrix();
        $this->seed(DatabaseSeeder::class);

        $rate = DB::table('salary_rates')->sole();
        $this->assertSame(['Imus', 600.0], [$rate->destination, (float) $rate->driver_pay]);
        // The depot the master data made is used, not a second one.
        $this->assertSame(1, DB::table('depots')->where('name', 'STA ROSA')->count());

        DB::table('salary_rates')->update(['driver_pay' => 700]);
        $this->seed(DatabaseSeeder::class);

        $this->assertEquals(700, DB::table('salary_rates')->value('driver_pay'));
    }

    public function test_without_the_spreadsheets_the_seed_still_runs(): void
    {
        $this->artisan('db:seed')
            ->expectsOutputToContain('No master data loaded')
            ->assertSuccessful();

        $this->assertDatabaseCount('truckers', 0);
        $this->assertDatabaseCount('stores', 0);
    }

    private function spreadsheets(): void
    {
        $this->workbook(ImportMasterData::MASTER, [
            'profit_center' => [],
            'logistic_trucker' => [['trucker_id', 'trucker_company_name', 'vat_code', 'wtax'], ['ABC', 'Abc Hauling', 'VATINP-S ', 'WC160']],
            'truck_user' => [],
            'truck_list' => [['truck_plate_number', 'trucker_id', 'truck_model'], ['NAA 1', 'ABC', 'Wing  Van']],
            'rates' => [['start_point', 'vehicle_type', 'rates', 'effective', 'province'], ['STA ROSA', 'wing van', '5000', '2025-10-01', 'Cavite']],
        ]);

        $this->workbook(ImportMasterData::STORES, [
            'customers' => [['customer_number', 'customer_name'], ['1001', 'Corner Store']],
        ]);
    }

    private function salaryMatrix(): void
    {
        $this->workbook(ImportSalaryMatrix::FILE, [
            'matrix' => [['Driver (Elf Truck)'], ['From\To', 'Imus'], ['DC Sta Rosa', '600']],
        ]);
    }

    // The least an .xlsx needs for Xlsx::rows(): several named sheets, cells with their column letter.
    private function workbook(string $name, array $sheets): void
    {
        $zip = new ZipArchive();
        $zip->open($this->folder . DIRECTORY_SEPARATOR . $name, ZipArchive::CREATE);

        $list = '';
        $relations = '';
        $number = 0;

        foreach ($sheets as $sheet => $rows) {
            $number++;
            $data = '';

            foreach ($rows as $index => $row) {
                $data .= '<row>';

                foreach ($row as $column => $value) {
                    $data .= '<c r="' . chr(65 + $column) . ($index + 1) . '" t="inlineStr"><is><t>' . $value . '</t></is></c>';
                }

                $data .= '</row>';
            }

            $list .= '<sheet name="' . $sheet . '" sheetId="' . $number . '" r:id="rId' . $number . '"/>';
            $relations .= '<Relationship Id="rId' . $number . '" Target="worksheets/sheet' . $number . '.xml"/>';
            $zip->addFromString('xl/worksheets/sheet' . $number . '.xml', '<worksheet><sheetData>' . $data . '</sheetData></worksheet>');
        }

        $zip->addFromString('xl/workbook.xml', '<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $list . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships>' . $relations . '</Relationships>');
        $zip->close();
    }
}
