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

    public function test_a_model_outside_the_allowed_list_is_rejected(): void
    {
        $this->postJson('/api/guesses', [
            'clientId' => 'c1',
            'model' => 'claude-opus-5-5',
            'image' => 'data:image/png;base64,iVBORw0KGgo=',
        ])->assertUnprocessable()->assertJsonValidationErrors('model');
    }

    public function test_clearing_the_canvas_removes_every_stroke(): void
    {
        $this->postJson('/api/strokes', [
            'clientId' => 'c1', 'brush' => 'round', 'color' => '#f53003', 'width' => 8, 'points' => [[10, 10]],
        ])->assertCreated();
        $this->getJson('/api/strokes')->assertJsonCount(1, 'strokes');

        $this->deleteJson('/api/strokes', ['clientId' => 'c2'])->assertAccepted();

        $this->getJson('/api/strokes')->assertJsonCount(0, 'strokes');
    }
}
