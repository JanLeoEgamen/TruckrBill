<?php

namespace Tests\Feature;

use App\Support\RateImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

// Rates -> Import: the template, the check, and the all-or-nothing save.
class RateImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADINGS = ['Depot', 'Truck type', 'Area', 'Province', 'City', 'Price per trip', 'Starts on'];

    private int $depot;

    private int $type;

    protected function setUp(): void
    {
        parent::setUp();

        $stamps = ['created_at' => now(), 'updated_at' => now()];
        $this->depot = (int) DB::table('depots')->insertGetId(['name' => 'PLARIDEL'] + $stamps);
        $this->type = (int) (DB::table('truck_types')->where('name', 'L300')->value('id')
            ?? DB::table('truck_types')->insertGetId(['name' => 'L300'] + $stamps));
    }

    private function rate(array $overrides = []): int
    {
        return (int) DB::table('rates')->insertGetId($overrides + [
            'depot_id' => $this->depot, 'truck_type_id' => $this->type, 'location' => 'MANILA', 'province' => 'Metro Manila',
            'city' => 'City of Manila', 'amount' => 3900, 'effective_date' => '2025-10-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function row(array $overrides = []): array
    {
        return array_values(array_replace([
            'depot' => 'PLARIDEL', 'type' => 'L300', 'area' => 'MANILA', 'province' => 'Metro Manila', 'city' => 'City of Manila',
            'price' => 3900, 'date' => '2025-10-01',
        ], $overrides));
    }

    private function file(array $rows, array $headings = self::HEADINGS): UploadedFile
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->setTitle('Rates')->fromArray([$headings, ...$rows], null, 'A1', true);

        return $this->upload($book);
    }

    private function upload(Spreadsheet $book): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'rates');
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'rates.xlsx', null, null, true);
    }

    private function send(UploadedFile $file, bool $preview = false)
    {
        return $this->actingAs($this->userWith('edit masterlists', 'view rates'))
            ->post(route('rates.import'), ['file' => $file, 'preview' => $preview ? '1' : '0'], ['Accept' => 'application/json']);
    }

    public function test_only_someone_who_may_edit_the_master_data_can_import(): void
    {
        $this->actingAs($this->userWith('view masterlists', 'view rates'));

        $this->get(route('rates.import.template'))->assertForbidden();
        $this->post(route('rates.import'), ['file' => $this->file([$this->row()])])->assertForbidden();
        $this->get(route('rates.index'))->assertOk()->assertDontSee('id="import-records"', false);

        $this->actingAs($this->userWith('view masterlists', 'edit masterlists', 'view rates'))
            ->get(route('rates.index'))->assertOk()->assertSee('id="import-records"', false);
    }

    public function test_the_check_saves_nothing_and_says_what_would_change(): void
    {
        $this->rate();

        $this->send($this->file([
            $this->row(['price' => '4,100']),
            $this->row(['city' => 'City of Pasig', 'price' => 4000]),
        ]), true)
            ->assertOk()
            ->assertJsonPath('message', '1 rate to add. 1 price to change.')
            ->assertJsonPath('details.0.1', '3,900.00 → 4,100.00')
            ->assertJsonPath('details.1.1', 'new, 4,000.00');

        $this->assertSame(1, DB::table('rates')->count());
        $this->assertSame(3900.0, (float) DB::table('rates')->value('amount'));
    }

    public function test_an_import_changes_the_same_rate_and_adds_a_new_start_date(): void
    {
        $id = $this->rate();

        // "Manila City" is the place "City of Manila" is.
        $this->send($this->file([
            $this->row(['city' => 'Manila City', 'price' => 4100]),
            $this->row(['price' => 4500, 'date' => '1/15/2026']),
        ]))->assertOk()->assertJsonPath('message', '1 rate added. 1 rate changed.');

        $this->assertSame(4100.0, (float) DB::table('rates')->where('id', $id)->value('amount'));
        $this->assertSame('City of Manila', DB::table('rates')->where('id', $id)->value('city'));

        $added = DB::table('rates')->where('id', '!=', $id)->first();
        $this->assertSame(['2026-01-15', 4500.0], [substr($added->effective_date, 0, 10), (float) $added->amount]);
    }

    public function test_one_bad_row_stores_nothing_and_every_problem_is_named(): void
    {
        $this->rate();

        $response = $this->send($this->file([
            $this->row(['city' => 'City of Pasig']),
            $this->row(['depot' => 'NOWHERE', 'type' => 'BOAT', 'price' => 'free', 'date' => 'soon']),
            $this->row(['province' => '', 'city' => 'Imus']),
            $this->row(['city' => 'City of Pasig', 'price' => 1234]),
            $this->row(['area' => '=1+1']),
        ]))->assertStatus(422);

        $errors = implode("\n", $response->json('errors.file'));

        $this->assertStringContainsString('Row 3: "NOWHERE" is not a depot. "BOAT" is not a truck type. Price per trip must be a number, 1 or more. Starts on must be a date', $errors);
        $this->assertStringContainsString('Row 4: a City needs its Province.', $errors);
        $this->assertStringContainsString('Row 5: row 2 is the same rate with another price.', $errors);
        $this->assertStringContainsString('Row 6: a cell holds a formula', $errors);
        $this->assertSame(1, DB::table('rates')->count());
    }

    public function test_the_downloaded_rates_go_back_unchanged(): void
    {
        $this->rate();
        $this->rate(['province' => 'Cavite', 'city' => null, 'location' => 'CAVITE', 'amount' => 5250.5]);

        $response = $this->actingAs($this->userWith('edit masterlists', 'view rates'))->get(route('rates.import.template', ['current' => 1]))
            ->assertOk()->assertDownload('rates.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'rates');
        file_put_contents($path, $response->streamedContent());
        $book = (new XlsxReader())->load($path);

        $this->assertSame(['Instructions', 'Rates', 'Lists'], $book->getSheetNames());

        $this->send(new UploadedFile($path, 'rates.xlsx', null, null, true))
            ->assertOk()->assertJsonPath('message', 'Nothing to import. 2 rates unchanged.');
    }

    public function test_the_download_has_one_row_per_place_and_a_new_date_on_it_is_appended(): void
    {
        $this->travelTo('2026-12-16 09:00');
        $this->rate(['amount' => 3900, 'effective_date' => '2025-10-01']);
        $this->rate(['amount' => 4000, 'effective_date' => '2026-06-01']);
        $this->rate(['amount' => 4200, 'effective_date' => '2027-01-01']);

        $response = $this->actingAs($this->userWith('edit masterlists', 'view rates'))->get(route('rates.import.template', ['current' => 1]))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'rates');
        file_put_contents($path, $response->streamedContent());
        $book = (new XlsxReader())->load($path);
        $sheet = $book->getSheetByName('Rates');

        $this->assertSame(2, $sheet->getHighestDataRow());
        $this->assertSame(4000.0, (float) $sheet->getCell('F2')->getValue());

        // The new price and date typed over the row.
        $sheet->setCellValue('F2', 4100);
        $sheet->setCellValue('G2', '12/01/2026');

        $this->send($this->upload($book))->assertOk()->assertJsonPath('message', '1 rate added.');
        $this->assertSame([3900.0, 4000.0, 4100.0, 4200.0], DB::table('rates')->orderBy('effective_date')->pluck('amount')->map(fn ($amount) => (float) $amount)->all());
    }

    public function test_a_file_that_is_not_the_template_is_refused(): void
    {
        $this->send(UploadedFile::fake()->createWithContent('rates.xlsx', 'not a workbook'))
            ->assertStatus(422)->assertJsonValidationErrors('file');

        $this->send($this->file([['PLARIDEL']], ['Depot']))->assertStatus(422)
            ->assertJsonPath('errors.file.0', 'Column Truck type, Area, Province, City, Price per trip, Starts on is missing on the Rates sheet. Download the template again and keep its headings in row 1.');

        $this->assertSame(['The file has no rates. Fill in the Rates sheet from row 2.'], RateImport::judge([self::HEADINGS])['errors']);
    }
}
