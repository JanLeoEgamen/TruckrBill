<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// VAT and withholding tax codes as a table: a trucker picks one of each, and a bill takes its rates
// from them. It replaces the typed tax fields of truckers and the three tax settings. The codes are the
// input tax codes of BOS and its withholding code list (the BOS output tax codes are for sales).
return new class extends Migration
{
    // code => [description, rate, relief, relief category]; all on the input VAT account.
    private const VAT = [
        'VATINP-F' => ['Input Tax - Foreign', 12, 'Taxable', 'Goods Other than Capital Goods'],
        'VATINP-FA' => ['Input Tax - Fixed Assets', 12, 'Taxable', 'Capital Goods'],
        'VATINP-PL' => ['Input Tax - Purchase Local', 12, 'Taxable', 'Goods Other than Capital Goods'],
        'VATINP-S' => ['Input Tax - Services', 12, 'Taxable', 'Services'],
        'VATIX' => ['Input Tax Exempt', 0, 'Exempt', null],
    ];

    private const VAT_ACCOUNT = '14100010';

    // code => [description, rate]. The source list has no rate column: it is the one in the description.
    private const WITHHOLDING = [
        'IC150' => ['Wtax Exempt', 0],
        'WC010' => ['Professional (C) - 10%', 10],
        'WC011' => ['Professional (C) - 15%', 15],
        'WC050' => ['Consultancy (C) - 10%', 10],
        'WC051' => ['Consultancy (C) - 15%', 15],
        'WC080' => ['Talent fees (C) - 10%', 10],
        'WC081' => ['Talent fees (C) - 15%', 15],
        'WC100' => ['Rentals (C) - 5%', 5],
        'WC120' => ['Contractors/Sub-contractors (C) - 2%', 2],
        'WC139' => ['Brokerage (C) - 10%', 10],
        'WC140' => ['Brokerage (C) - 15%', 15],
        'WC158' => ['Suppliers of goods (C) - 1%', 1],
        'WC160' => ['Suppliers of Services (C) - 2%', 2],
        'WC515' => ['Commissions (C) - 5%', 5],
        'WC516' => ['Commissions (C) - 10%', 10],
        'WI010' => ['Professionals (I) - 5%', 5],
        'WI011' => ['Professionals (I) - 10%', 10],
        'WI050' => ['Consultancy (I) - 5%', 5],
        'WI051' => ['Consultancy (I) - 10%', 10],
        'WI080' => ['Talent fees (I) - 5%', 5],
        'WI081' => ['Talent fees (I) - 10%', 10],
        'WI100' => ['Rentals (I) - 5%', 5],
        'WI120' => ['Contractors/Sub-contractors (I) - 2%', 2],
        'WI139' => ['Brokerage (I) - 5%', 5],
        'WI140' => ['Brokerage (I) - 10%', 10],
        'WI158' => ['Suppliers of goods (I) - 1%', 1],
        'WI160' => ['Suppliers of services (I) - 2%', 2],
        'WI515' => ['Commissions (I) - 5%', 5],
        'WI516' => ['Commissions (I) - 10%', 10],
    ];

    public function up(): void
    {
        // Before anything changes (MariaDB cannot roll a table change back): a code typed on a trucker
        // that is not in the list would be lost with its column.
        $this->refuseUnknownCodes();

        Schema::create('tax_codes', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // 'VAT' or 'Withholding'
            $table->string('code', 20)->unique();
            $table->string('description', 100);
            $table->decimal('rate', 5, 2)->default(0);
            $table->string('gl_account_number', 30)->nullable();
            $table->string('vat_relief', 30)->nullable();
            $table->string('vat_relief_category', 60)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $this->insertCodes();

        Schema::table('truckers', function (Blueprint $table) {
            $table->foreignId('vat_code_id')->nullable()->constrained('tax_codes');
            $table->foreignId('wtax_code_id')->nullable()->constrained('tax_codes');
        });

        // What a bill was made with, so a later change of a code or a trucker never alters it.
        Schema::table('bills', function (Blueprint $table) {
            $table->string('vat_code', 20)->nullable();
            $table->string('vat_code_name', 100)->nullable();
            $table->string('wtax_code', 20)->nullable();
            $table->string('wtax_name', 100)->nullable();
        });

        $ids = DB::table('tax_codes')->pluck('id', 'code');

        foreach (DB::table('truckers')->get(['id', 'vat_code', 'vat_code_name', 'wtax_code', 'wtax_name']) as $trucker) {
            DB::table('truckers')->where('id', $trucker->id)->update([
                'vat_code_id' => $ids[$this->clean($trucker->vat_code)] ?? null,
                'wtax_code_id' => $ids[$this->clean($trucker->wtax_code)] ?? null,
            ]);

            DB::table('bills')->where('trucker_id', $trucker->id)->update([
                'vat_code' => $trucker->vat_code, 'vat_code_name' => $trucker->vat_code_name,
                'wtax_code' => $trucker->wtax_code, 'wtax_name' => $trucker->wtax_name,
            ]);
        }

        Schema::table('truckers', function (Blueprint $table) {
            $table->dropColumn(['vat_code', 'vat_code_name', 'wtax_code', 'wtax_name']);
        });
    }

    public function down(): void
    {
        Schema::table('truckers', function (Blueprint $table) {
            $table->string('vat_code', 20)->nullable();
            $table->string('vat_code_name', 100)->nullable();
            $table->string('wtax_code', 20)->nullable();
            $table->string('wtax_name', 100)->nullable();
        });

        $codes = DB::table('tax_codes')->get()->keyBy('id');

        foreach (DB::table('truckers')->get(['id', 'vat_code_id', 'wtax_code_id']) as $trucker) {
            DB::table('truckers')->where('id', $trucker->id)->update([
                'vat_code' => $codes[$trucker->vat_code_id]->code ?? null,
                'vat_code_name' => $codes[$trucker->vat_code_id]->description ?? null,
                'wtax_code' => $codes[$trucker->wtax_code_id]->code ?? null,
                'wtax_name' => $codes[$trucker->wtax_code_id]->description ?? null,
            ]);
        }

        Schema::table('truckers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vat_code_id');
            $table->dropConstrainedForeignId('wtax_code_id');
        });

        Schema::table('bills', function (Blueprint $table) {
            $table->dropColumn(['vat_code', 'vat_code_name', 'wtax_code', 'wtax_name']);
        });

        Schema::dropIfExists('tax_codes');
    }

    private function insertCodes(): void
    {
        $rows = [];
        $row = fn (string $type, string $code, string $description, int $rate, ?string $account = null, ?string $relief = null, ?string $category = null) => [
            'type' => $type, 'code' => $code, 'description' => $description, 'rate' => $rate,
            'gl_account_number' => $account, 'vat_relief' => $relief, 'vat_relief_category' => $category,
            'created_at' => now(), 'updated_at' => now(),
        ];

        foreach (self::VAT as $code => [$description, $rate, $relief, $category]) {
            $rows[] = $row('VAT', $code, $description, $rate, self::VAT_ACCOUNT, $relief, $category);
        }

        foreach (self::WITHHOLDING as $code => [$description, $rate]) {
            $rows[] = $row('Withholding', $code, $description, $rate);
        }

        DB::table('tax_codes')->insert($rows);
    }

    private function refuseUnknownCodes(): void
    {
        $unknown = [];

        foreach (DB::table('truckers')->whereNull('deleted_at')->get(['code', 'vat_code', 'wtax_code']) as $trucker) {
            foreach ([[$trucker->vat_code, self::VAT], [$trucker->wtax_code, self::WITHHOLDING]] as [$typed, $known]) {
                if ($this->clean($typed) !== '' && ! isset($known[$this->clean($typed)])) {
                    $unknown[] = $trucker->code . ' has "' . $typed . '"';
                }
            }
        }

        if ($unknown !== []) {
            throw new RuntimeException('Fix these tax codes on the truckers first, then migrate again: ' . implode(', ', $unknown) . '.');
        }
    }

    // The typed codes carry stray spaces.
    private function clean(?string $code): string
    {
        return mb_strtoupper(trim((string) $code));
    }
};
