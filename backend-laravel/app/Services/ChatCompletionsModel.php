<?php

namespace App\Services;

use App\Contracts\LanguageModel;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Works with any chat-completions compatible endpoint, including a model on your own server. */
class ChatCompletionsModel implements LanguageModel
{
    public function json(string $instructions, string $input): ?array
    {
        try {
            $text = Http::withToken(config()->string('cadence.assistant.key'))
                ->timeout(config()->integer('cadence.assistant.timeout_seconds'))
                ->post(config()->string('cadence.assistant.endpoint'), [
                    'model' => config()->string('cadence.assistant.model'),
                    'messages' => [['role' => 'system', 'content' => $instructions], ['role' => 'user', 'content' => $input]],
                ])->throw()->json('choices.0.message.content');
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $data = is_string($text) ? json_decode($text, true) : null;

        return is_array($data) ? $data : null;
    }
}
