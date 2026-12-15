<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

// A small trucking world: one depot, one VAT trucker with one L300, two stores and their prices.
trait MakesTruckingData
{
    // A GL account by its name, made once; its number is made up from the name.
    protected function glAccount(string $name): int
    {
        return (int) (DB::table('gl_accounts')->where('name', $name)->value('id')
            ?? DB::table('gl_accounts')->insertGetId(['name' => $name, 'account_number' => (string) crc32($name), 'created_at' => now(), 'updated_at' => now()]));
    }

    protected int $depotId;

    protected int $truckerId;

    protected int $truckId;

    protected function makeTruckingData(): void
    {
        // BusinessRoleSeeder makes the depots; a test that does not run it gets one here.
        $this->depotId = (int) (DB::table('depots')->where('name', 'STA ROSA')->value('id')
            ?? DB::table('depots')->insertGetId(['name' => 'STA ROSA', 'profit_center' => 'BVBNEGDESTA']));

        $this->truckerId = (int) DB::table('truckers')->insertGetId([
            'code' => 'TST', 'company_name' => 'Sample Trucking', 'bos_code' => '3000001',
            'vat_code_id' => $this->taxCodeId('VATINP-S'), 'wtax_code_id' => $this->taxCodeId('WC160'),
        ]);

        $this->truckId = (int) DB::table('trucks')->insertGetId([
            'plate_number' => 'ABC 1234', 'trucker_id' => $this->truckerId, 'truck_type_id' => $this->truckTypeId('L300'),
        ]);

        DB::table('stores')->insert([
            ['code' => '100', 'name' => 'Taguig Store', 'city' => 'Taguig', 'province' => 'Metro Manila', 'location' => 'MANILA'],
            ['code' => '200', 'name' => 'Tagaytay Store', 'city' => 'Tagaytay City', 'province' => 'Cavite', 'location' => 'CAVITE'],
        ]);

        $rate = fn (string $province, ?string $city, string $location, float $amount, string $from = '2025-10-01') => [
            'depot_id' => $this->depotId, 'truck_type_id' => $this->truckTypeId('L300'), 'province' => $province, 'city' => $city,
            'location' => $location, 'amount' => $amount, 'effective_date' => $from,
        ];

        DB::table('rates')->insert([
            $rate('Metro Manila', 'Taguig', 'MANILA', 3850),
            $rate('Cavite', null, 'CAVITE', 4400),
        ]);
    }

    // The truck types and the tax codes come with the migrations.
    protected function truckTypeId(string $name): int
    {
        return (int) DB::table('truck_types')->where('name', $name)->value('id');
    }

    protected function taxCodeId(string $code): int
    {
        return (int) DB::table('tax_codes')->where('code', $code)->value('id');
    }

    protected function trip(array $attributes = []): int
    {
        return (int) DB::table('trips')->insertGetId($attributes + [
            'delivery_date' => '2026-12-04', 'depot_id' => $this->depotId, 'truck_id' => $this->truckId,
            'trucker_id' => $this->truckerId, 'truck_type_id' => $this->truckTypeId('L300'), 'status' => 'pending', 'rate' => 3850,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
