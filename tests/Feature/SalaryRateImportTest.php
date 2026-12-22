<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

// Salary matrix -> Import. What it shares with the rates import is tested in RateImportTest.
class SalaryRateImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADINGS = ['From (depot)', 'Truck type', 'To', 'Driver pay per trip', 'Crew pay per trip', 'Starts on'];

    private int $depot;

    private int $type;

    protected function setUp(): void
    {
        parent::setUp();

        $stamps = ['created_at' => now(), 'updated_at' => now()];
        $this->depot = (int) DB::table('depots')->insertGetId(['name' => 'MADERA'] + $stamps);
        $this->type = (int) (DB::table('truck_types')->where('name', 'ELF')->value('id')
            ?? DB::table('truck_types')->insertGetId(['name' => 'ELF'] + $stamps));
    }

    private function salary(array $overrides = []): int
    {
        return (int) DB::table('salary_rates')->insertGetId($overrides + [
            'depot_id' => $this->depot, 'truck_type_id' => $this->type, 'destination' => 'City of Tarlac (Capital)',
            'driver_pay' => 750, 'crew_pay' => 500, 'effective_date' => '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function file(array $rows): UploadedFile
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->setTitle('Salary matrix')->fromArray([self::HEADINGS, ...$rows], null, 'A1', true);

        $path = tempnam(sys_get_temp_dir(), 'salary');
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'salary.xlsx', null, null, true);
    }

    private function send(UploadedFile $file, bool $preview = false)
    {
        return $this->actingAs($this->userWith('edit masterlists', 'view rates'))
            ->post(route('salary-rates.import'), ['file' => $file, 'preview' => $preview ? '1' : '0'], ['Accept' => 'application/json']);
    }

    public function test_only_someone_who_may_edit_the_master_data_can_import(): void
    {
        $this->actingAs($this->userWith('view masterlists', 'view rates'));

        $this->get(route('salary-rates.import.template'))->assertForbidden();
        $this->post(route('salary-rates.import'), ['file' => $this->file([])])->assertForbidden();
        $this->get(route('salary-rates.index'))->assertOk()->assertDontSee('id="import-records"', false);

        $this->actingAs($this->userWith('view masterlists', 'edit masterlists', 'view rates'))
            ->get(route('salary-rates.index'))->assertOk()->assertSee('id="import-records"', false)->assertSee('Import salary rates');
    }

    public function test_the_check_names_each_amount_that_changes_and_the_import_saves_them(): void
    {
        $id = $this->salary();
        $file = fn () => $this->file([
            // "Tarlac" is the place "City of Tarlac (Capital)" is; only the driver's pay differs.
            ['MADERA', 'ELF', 'Tarlac', 800, 500, '2026-01-01'],
            ['madera', 'elf', 'Plaridel', 250, 0, '2026-01-01'],
        ]);

        $this->send($file(), true)->assertOk()
            ->assertJsonPath('message', '1 salary rate to add. 1 salary rate to change.')
            ->assertJsonPath('details.0.1', 'Driver 750.00 → 800.00')
            ->assertJsonPath('details.1.1', 'new, Driver 250.00, Crew 0.00');
        $this->assertSame(1, DB::table('salary_rates')->count());

        $this->send($file())->assertOk()->assertJsonPath('message', '1 salary rate added. 1 salary rate changed.');

        $changed = DB::table('salary_rates')->where('id', $id)->first();
        $this->assertSame(['City of Tarlac (Capital)', 800.0, 500.0], [$changed->destination, (float) $changed->driver_pay, (float) $changed->crew_pay]);
        $this->assertSame(['Plaridel', 0.0], [DB::table('salary_rates')->where('id', '!=', $id)->value('destination'), (float) DB::table('salary_rates')->where('id', '!=', $id)->value('crew_pay')]);
    }

    public function test_a_row_without_a_destination_or_an_amount_stores_nothing(): void
    {
        $response = $this->send($this->file([
            ['MADERA', 'ELF', 'Plaridel', 250, 150, '2026-01-01'],
            ['MADERA', 'ELF', '', 250, '', '2026-01-01'],
            ['MADERA', 'ELF', 'Plaridel', 250, 175, '2026-01-01'],
        ]))->assertStatus(422);

        $this->assertSame([
            'Row 3: To is required. Crew pay per trip must be a number, 0 or more.',
            'Row 4: row 2 is the same salary rate with other amounts.',
        ], $response->json('errors.file'));
        $this->assertSame(0, DB::table('salary_rates')->count());
    }

    public function test_the_downloaded_matrix_goes_back_unchanged(): void
    {
        $this->salary();
        $this->salary(['destination' => 'Plaridel', 'driver_pay' => 250.5, 'crew_pay' => 0]);

        $response = $this->actingAs($this->userWith('edit masterlists', 'view rates'))->get(route('salary-rates.import.template', ['current' => 1]))
            ->assertOk()->assertDownload('salary-rates.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'salary');
        file_put_contents($path, $response->streamedContent());

        $this->send(new UploadedFile($path, 'salary-rates.xlsx', null, null, true))
            ->assertOk()->assertJsonPath('message', 'Nothing to import. 2 salary rates unchanged.');
    }
}
