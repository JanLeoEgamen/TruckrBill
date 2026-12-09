<?php

namespace Tests\Feature;

use Tests\TestCase;

// The Export menu of every table asks first, in a dialog that moves and looks like <x-ui.modal>.
class ExportConfirmationTest extends TestCase
{
    public function test_the_table_export_asks_for_confirmation(): void
    {
        $toolbar = file_get_contents(resource_path('views/components/ui/table-toolbar.blade.php'));
        $script = file_get_contents(resource_path('js/ui/table-toolbar.js'));

        $this->assertStringContainsString('data-confirm-text', $toolbar);
        $this->assertStringContainsString("import('./confirm-dialog.js')", $script);
        $this->assertFileExists(resource_path('js/ui/confirm-dialog.js'));
    }

    // The export confirmation must move and look like <x-ui.modal>, which other confirmations
    // use: same backdrop and panel animation, pill buttons.
    public function test_the_export_confirmation_matches_the_modal_component(): void
    {
        $modal = file_get_contents(resource_path('views/components/ui/modal.blade.php'));
        $dialog = file_get_contents(resource_path('js/ui/confirm-dialog.js'));

        foreach (['bg-gray-900/60', 'backdrop-blur-sm', 'duration-300', 'scale-95', 'rounded-2xl', 'duration-200', '!opacity-100', '!scale-100'] as $class) {
            $this->assertStringContainsString($class, $modal, $class . ' (modal)');
            $this->assertStringContainsString($class, $dialog, $class . ' (confirm dialog)');
        }
    }
}
