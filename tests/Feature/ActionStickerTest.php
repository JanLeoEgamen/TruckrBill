<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

class ActionStickerTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
    }

    public function test_the_feed_and_the_corner_need_view_work_queue(): void
    {
        $this->actingAs($this->userWith('view trips'))->getJson(route('action-stickers.index'))->assertForbidden();

        $this->get(route('profile.edit'))->assertOk()->assertDontSee('data-action-stickers', false);

        $this->actingAs($this->userWith('view work-queue'))->get(route('profile.edit'))
            ->assertOk()->assertSee('data-action-stickers', false);
    }

    public function test_a_guest_cannot_read_the_feed(): void
    {
        $this->getJson(route('action-stickers.index'))->assertUnauthorized();
    }

    public function test_the_stickers_are_the_work_queue_with_approvals_first_and_a_total(): void
    {
        $this->trip(['status' => 'confirmed']);
        $this->bill('for_manager');
        $this->bill('for_manager');
        $this->bill('closed');

        $user = $this->approving($this->userWith('view work-queue', 'view trips', 'view bills', 'dispatch trips'), 'bill_final');

        $response = $this->actingAs($user)->getJson(route('action-stickers.index'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $stickers = $response->json('stickers');

        // The approval someone waits on comes before the plain reminder; a closed bill is not asked for.
        $this->assertSame(['Bills.for_manager', 'Trips.confirmed'], array_column($stickers, 'key'));
        $this->assertSame('2nd approval', $stickers[0]['title']);
        $this->assertTrue($stickers[0]['urgent']);
        $this->assertSame(2, $stickers[0]['count']);
        $this->assertFalse($stickers[1]['urgent']);
        $this->assertSame(3, $response->json('total'));
        $this->assertSame(route('bills.index', ['status' => 'for_manager']), $stickers[0]['url']);
    }

    public function test_a_sticker_says_what_to_do_and_carries_its_picture(): void
    {
        $this->bill('for_logistics');

        $stickers = $this->actingAs($this->approving($this->userWith('view work-queue', 'view bills'), 'bill_first'))
            ->getJson(route('action-stickers.index'))->json('stickers');

        $this->assertCount(1, $stickers);
        $this->assertSame('1st approval', $stickers[0]['title']);
        $this->assertSame('Bills', $stickers[0]['group']);
        $this->assertSame('pen', $stickers[0]['icon']);
    }

    public function test_a_trucker_only_gets_stickers_for_their_own_company(): void
    {
        $this->trip(['status' => 'pending']);
        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking']);

        $stranger = $this->userWith('view work-queue', 'confirm trips');
        DB::table('users')->where('id', $stranger->id)->update(['trucker_id' => $other]);

        $this->actingAs($stranger->fresh())->getJson(route('action-stickers.index'))->assertOk()
            ->assertJsonPath('total', 0)->assertJsonCount(0, 'stickers');

        $owner = $this->userWith('view work-queue', 'confirm trips');
        DB::table('users')->where('id', $owner->id)->update(['trucker_id' => $this->truckerId]);

        $this->actingAs($owner->fresh())->getJson(route('action-stickers.index'))
            ->assertJsonPath('total', 1)->assertJsonPath('stickers.0.key', 'Trips.pending');
    }

    public function test_the_feed_keeps_the_flash_message_for_the_next_page(): void
    {
        $this->actingAs($this->userWith('view work-queue'))
            ->withSession(['success' => 'Saved.'])
            ->getJson(route('action-stickers.index'))->assertOk();

        $this->assertSame('Saved.', session('success'));
    }

    private function bill(string $status): void
    {
        static $number = 0;

        DB::table('bills')->insert([
            'number' => 'STK' . ++$number, 'trucker_id' => $this->truckerId, 'status' => $status, 'total' => 1000,
            'period_start' => '2026-11-26', 'period_end' => '2026-11-29',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
