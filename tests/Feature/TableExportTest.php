<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Every table's toolbar has the Export menu (Excel / PDF). The files themselves are built
// in the browser (resources/js/ui/table-export.js); here the markup it relies on is checked.
class TableExportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Each page with a table: its route, and the title its export is named after.
     *
     * @return array<string, array{string, string}>
     */
    public static function tables(): array
    {
        return [
            'roles' => ['roles.index', 'Roles'],
            'users' => ['users.index', 'Users'],
        ];
    }

    #[DataProvider('tables')]
    public function test_every_table_toolbar_offers_excel_and_pdf(string $route, string $title): void
    {
        $html = $this->actingAs($this->superAdmin())->get(route($route))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-table-export-toggle'));
        $this->assertStringContainsString('data-table-export="xlsx"', $html);
        $this->assertStringContainsString('data-table-export="pdf"', $html);
        $this->assertStringContainsString('data-export-title="' . $title . '"', $html);

        // The running number and the action buttons are never exported.
        // The Orders table has no Actions column: a row opens its order.
        $this->assertStringContainsString('<th scope="col" data-no-export', $html);
        $this->assertGreaterThanOrEqual($route === 'orders.index' ? 1 : 2, substr_count($html, 'data-no-export'));
    }
}
