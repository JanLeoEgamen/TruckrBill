<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImageViewerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_layout_carries_the_image_viewer_once(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('id="image-viewer"', false);

        $html = $this->actingAs($this->superAdmin())->get(route('users.index'))->getContent();

        $this->assertSame(1, substr_count($html, 'id="image-viewer"'));
    }
}
