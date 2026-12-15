<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// A GL account is a number and a name. Truckers and tax codes pick one from the list instead of typing it,
// so what they had typed becomes accounts of the list first.
return new class extends Migration
{
    // The account of every input VAT code; the codes never had a name for it.
    private const INPUT_VAT = ['14100010' => 'Input VAT'];

    public function up(): void
    {
        Schema::table('gl_accounts', function (Blueprint $table) {
            $table->dropUnique(['name']);
            // Null only for an account made before the number existed: the form asks for it.
            $table->string('account_number', 30)->nullable()->unique();
        });

        Schema::table('bill_charges', function (Blueprint $table) {
            $table->string('gl_account', 30)->nullable();
        });

        foreach (['truckers', 'tax_codes'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('gl_account_id')->nullable()->constrained('gl_accounts');
            });
        }

        // One account per number; the first name typed for it is kept.
        foreach (DB::table('truckers')->orderBy('id')->get(['id', 'gl_account_number', 'gl_account_description']) as $trucker) {
            $this->link('truckers', $trucker->id, $trucker->gl_account_number, $trucker->gl_account_description);
        }

        foreach (DB::table('tax_codes')->orderBy('id')->get(['id', 'gl_account_number']) as $code) {
            $this->link('tax_codes', $code->id, $code->gl_account_number, self::INPUT_VAT[trim((string) $code->gl_account_number)] ?? null);
        }

        Schema::table('truckers', function (Blueprint $table) {
            $table->dropColumn(['gl_account_number', 'gl_account_description']);
        });

        Schema::table('tax_codes', function (Blueprint $table) {
            $table->dropColumn('gl_account_number');
        });
    }

    public function down(): void
    {
        Schema::table('truckers', function (Blueprint $table) {
            $table->string('gl_account_number', 30)->nullable();
            $table->string('gl_account_description', 100)->nullable();
        });

        Schema::table('tax_codes', function (Blueprint $table) {
            $table->string('gl_account_number', 30)->nullable();
        });

        $accounts = DB::table('gl_accounts')->get()->keyBy('id');

        foreach (['truckers', 'tax_codes'] as $name) {
            foreach (DB::table($name)->whereNotNull('gl_account_id')->get(['id', 'gl_account_id']) as $row) {
                $account = $accounts[$row->gl_account_id];
                $values = ['gl_account_number' => $account->account_number];

                if ($name === 'truckers') {
                    $values['gl_account_description'] = mb_substr($account->name, 0, 100);
                }

                DB::table($name)->where('id', $row->id)->update($values);
            }

            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('gl_account_id');
            });
        }

        Schema::table('bill_charges', function (Blueprint $table) {
            $table->dropColumn('gl_account');
        });

        Schema::table('gl_accounts', function (Blueprint $table) {
            $table->dropUnique(['account_number']);
        });

        // Names may repeat now and could not before: the later ones are told apart by their id.
        foreach (DB::table('gl_accounts')->orderBy('id')->get(['id', 'name'])->groupBy(fn (object $row) => mb_strtolower($row->name)) as $same) {
            foreach ($same->slice(1) as $account) {
                DB::table('gl_accounts')->where('id', $account->id)->update(['name' => mb_substr($account->name, 0, 130) . ' (' . $account->id . ')']);
            }
        }

        Schema::table('gl_accounts', function (Blueprint $table) {
            $table->dropColumn('account_number');
            $table->unique('name');
        });
    }

    private function link(string $table, int $id, ?string $number, ?string $name): void
    {
        $number = trim((string) $number);

        if ($number === '') {
            return;
        }

        $name = trim((string) $name) ?: $number;
        $account = DB::table('gl_accounts')->where('account_number', $number)->value('id');

        if (! $account) {
            // An account of this name that has no number yet takes it.
            $account = DB::table('gl_accounts')->where('name', $name)->whereNull('account_number')->value('id');

            if ($account) {
                DB::table('gl_accounts')->where('id', $account)->update(['account_number' => $number, 'updated_at' => now()]);
            } else {
                $account = DB::table('gl_accounts')->insertGetId([
                    'account_number' => $number, 'name' => $name, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        DB::table($table)->where('id', $id)->update(['gl_account_id' => $account]);
    }
};
