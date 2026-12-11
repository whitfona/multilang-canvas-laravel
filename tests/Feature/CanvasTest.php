<?php

namespace Tests\Feature;

use Tests\TestCase;

class CanvasTest extends TestCase
{
    public function test_the_canvas_page_is_served_by_php(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertHeader('X-Served-By', 'php');
    }

    public function test_meta_identifies_the_php_backend(): void
    {
        $this->getJson('/api/meta')->assertOk()->assertJson(['adapter' => 'php']);
    }

    public function test_an_unknown_brush_is_rejected(): void
    {
        $this->postJson('/api/strokes', [
            'clientId' => 'c1',
            'brush' => 'laser',
            'color' => '#f53003',
            'width' => 8,
            'points' => [[10, 10]],
        ])->assertUnprocessable()->assertJsonValidationErrors('brush');
    }
}
