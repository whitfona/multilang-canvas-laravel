<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Files\Image;
use Throwable;

use function Laravel\Ai\agent;

class GuessController
{
    public const MODELS = [
        'claude-haiku-5-5' => ['label' => 'Claude Haiku 5.5', 'provider' => 'Anthropic'],
        'openai/gpt-6-sol' => ['label' => 'GPT-6 Sol', 'provider' => 'OpenAI'],
        'google/gemma-4-31b' => ['label' => 'Gemma 4', 'provider' => 'Google'],
        'xai/grok-4-7' => ['label' => 'Grok 4.7', 'provider' => 'xAI'],
        'moonshotai/kimi-k3-1-highspeed' => ['label' => 'Kimi K3.1', 'provider' => 'Moonshot'],
    ];

    private const INSTRUCTIONS = 'You are playing Pictionary at a Laravel meetup. People draw quick sketches together on a shared canvas. '
        .'Guess what the sketch shows in at most 8 words. If the canvas is empty or only scribbles, say so playfully.';

    private const COOLDOWN_MS = 4000;

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'clientId' => ['required', 'string', 'max:64'],
            'model' => ['required', Rule::in(array_keys(self::MODELS))],
            'image' => ['required', 'string', 'starts_with:data:image/png;base64,', 'max:1000000'],
        ]);

        if (! config('ai.providers.laravel-cloud.key')) {
            return response()->json(['message' => "The Model Gateway isn't attached to this environment."], 503);
        }

        // One guess per window across all three apps, so a busy room can't drain the credits.
        $window = 'canvas:ai:'.intdiv((int) floor(microtime(true) * 1000), self::COOLDOWN_MS);
        if (Redis::incr($window) > 1) {
            return response()->json(['message' => 'Someone just asked the AI. Try again in a few seconds.'], 429);
        }
        Redis::expire($window, 10);

        $model = self::MODELS[$input['model']];
        $guess = [
            'id' => (string) Str::uuid(),
            'clientId' => $input['clientId'],
            'model' => $input['model'],
            'modelLabel' => $model['label'],
            'provider' => $model['provider'],
            'adapter' => 'php',
        ];
        $this->broadcast('ai.thinking', $guess);

        $started = microtime(true);
        try {
            $response = agent(self::INSTRUCTIONS)->prompt(
                'What does this sketch show?',
                attachments: [Image::fromBase64(Str::after($input['image'], 'base64,'), 'image/png')],
                provider: Lab::LaravelCloud,
                model: $input['model'],
                timeout: 15,
            );
            $guess['guess'] = Str::limit(trim($response->text), 120);
        } catch (Throwable $e) {
            report($e);
            $guess['guess'] = null;
            $guess['error'] = "{$model['label']} didn't answer. Try another model.";
        }

        $guess['ms'] = (int) round((microtime(true) - $started) * 1000);
        $guess['createdAt'] = now()->toIso8601ZuluString('millisecond');
        $this->broadcast('ai.guessed', $guess);

        return response()->json(['guess' => $guess], isset($guess['error']) ? 502 : 201);
    }

    private function broadcast(string $event, array $payload): void
    {
        try {
            Broadcast::on('canvas')->as($event)->with($payload)->sendNow();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
