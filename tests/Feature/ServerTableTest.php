<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ServerTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// What a table in `serverSide: true` mode may ask for, and the word search the server does for it.
// Tested on the users table, since no staff table of this app grows per record yet.
class ServerTableTest extends TestCase
{
    use RefreshDatabase;

    private function found(string $text): int
    {
        $words = ServerTable::params(Request::create('/x', 'GET', ['search' => ['value' => $text]]))['words'];
        $query = DB::table('users');

        ServerTable::search($query, $words, ['first_name', 'last_name', 'email']);

        return $query->count();
    }

    public function test_nothing_can_ask_for_the_whole_table_in_one_request(): void
    {
        $length = fn (int $asked) => ServerTable::params(Request::create('/x', 'GET', ['length' => $asked]))['length'];

        $this->assertSame(10, $length(-1), '"all" is not honoured');
        $this->assertSame(10, $length(0));
        $this->assertSame(ServerTable::MAX_LENGTH, $length(1000000));
        $this->assertSame(25, $length(25));
    }

    public function test_the_other_parameters_are_read_safely(): void
    {
        $params = ServerTable::params(Request::create('/x', 'GET', [
            'draw' => '7', 'start' => '-5', 'order' => [['column' => '3', 'dir' => 'ASC; DROP TABLE users']],
            'search' => ['value' => 'a b c d e f g h'],
        ]));

        $this->assertSame(7, $params['draw']);
        $this->assertSame(0, $params['start']);
        $this->assertSame(3, $params['column']);
        $this->assertSame('desc', $params['dir'], 'only asc or desc, never text from the request');
        $this->assertCount(6, $params['words'], 'at most six search words');
    }

    public function test_the_search_needs_every_word_in_any_place_and_any_case(): void
    {
        User::factory()->create(['first_name' => 'Zelda', 'last_name' => 'Quimby', 'email' => 'zelda@mail.test']);
        User::factory()->count(4)->create(['first_name' => 'Pat', 'last_name' => 'Lee']);

        $this->assertSame(1, $this->found('zelda'), 'the first name');
        $this->assertSame(1, $this->found('QUIMBY'), 'the last name, any case');
        $this->assertSame(1, $this->found('zelda quimby'), 'every word');
        $this->assertSame(1, $this->found('quimby mail.test'), 'in different places');
        $this->assertSame(0, $this->found('zelda nobody'), 'a word nowhere means no row');
        $this->assertSame(5, $this->found(''), 'no search, every row');
    }

    public function test_a_wildcard_is_text_not_everything(): void
    {
        User::factory()->count(3)->create();

        $this->assertSame(0, $this->found('%'));
        $this->assertSame(0, $this->found('_'));
        $this->assertSame(0, $this->found('!'));
    }
}
