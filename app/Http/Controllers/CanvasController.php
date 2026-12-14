<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class CanvasController
{
    private const STROKES_KEY = 'canvas:strokes';

    private const STROKE_TTL_MS = 10000;

    private const CHANNEL = 'canvas';

    public function meta(): JsonResponse
    {
        return response()->json([
            'adapter' => 'php',
            'framework' => 'Laravel '.app()->version(),
            'runtime' => 'PHP '.PHP_VERSION,
            'instance' => gethostname(),
            'region' => env('CANVAS_REGION', 'local'),
            'links' => [
                'php' => env('CANVAS_PHP_URL', '/'),
                'rust' => env('CANVAS_RUST_URL', '#'),
                'go' => env('CANVAS_GO_URL', '#'),
            ],
            'ai' => [
                'enabled' => (bool) config('ai.providers.laravel-cloud.key'),
                'models' => collect(GuessController::MODELS)
                    ->map(fn (array $model, string $id) => ['id' => $id, ...$model])
                    ->values(),
            ],
            'reverb' => config('broadcasting.default') === 'reverb' ? [
                'key' => config('broadcasting.connections.reverb.key'),
                'host' => config('broadcasting.connections.reverb.options.host'),
                'port' => (int) config('broadcasting.connections.reverb.options.port'),
                'scheme' => config('broadcasting.connections.reverb.options.scheme'),
                'channel' => self::CHANNEL,
            ] : null,
        ]);
    }

    public function index(): JsonResponse
    {
        $cutoff = $this->nowMs() - self::STROKE_TTL_MS;
        Redis::zremrangebyscore(self::STROKES_KEY, '-inf', $cutoff);

        $strokes = array_map(
            fn (string $json) => json_decode($json, true),
            Redis::zrangebyscore(self::STROKES_KEY, $cutoff, '+inf'),
        );

        return response()->json(['strokes' => $strokes]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'clientId' => ['required', 'string', 'max:64'],
            'brush' => ['required', Rule::in(['round', 'marker', 'spray', 'pixel'])],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'width' => ['required', 'integer', 'between:1,64'],
            'points' => ['required', 'array', 'min:1', 'max:400'],
            'points.*' => ['array', 'size:2'],
            'points.*.*' => ['integer', 'between:0,2000'],
        ]);

        $now = $this->nowMs();
        $stroke = [
            'id' => (string) Str::uuid(),
            ...$input,
            'adapter' => 'php',
            'createdAt' => now()->toIso8601ZuluString('millisecond'),
        ];

        Redis::zadd(self::STROKES_KEY, $now, json_encode($stroke));
        Redis::zremrangebyscore(self::STROKES_KEY, '-inf', $now - self::STROKE_TTL_MS);

        $this->broadcast('stroke.created', $stroke);

        return response()->json(['stroke' => $stroke], 201);
    }

    public function clear(Request $request): JsonResponse
    {
        $input = $request->validate(['clientId' => ['required', 'string', 'max:64']]);

        Redis::del(self::STROKES_KEY);

        $this->broadcast('canvas.cleared', [...$input, 'adapter' => 'php']);

        return response()->json(null, 202);
    }

    public function cursor(Request $request): JsonResponse
    {
        $input = $request->validate([
            'clientId' => ['required', 'string', 'max:64'],
            'x' => ['nullable', 'integer', 'between:0,2000'],
            'y' => ['nullable', 'integer', 'between:0,2000'],
        ]);

        $this->broadcast('cursor.moved', [...$input, 'adapter' => 'php']);

        return response()->json(null, 202);
    }

    private function broadcast(string $event, array $payload): void
    {
        // A Reverb hiccup should not lose the stroke, which is already saved.
        try {
            Broadcast::on(self::CHANNEL)->as($event)->with($payload)->sendNow();
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }
}
