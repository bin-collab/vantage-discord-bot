<?php

namespace App\Services\AI;

use App\Models\AiSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class LlmClient
{
    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @return array{content: string, model: string}
     */
    public function chat(array $messages, ?string $overrideSystemPrompt = null): array
    {
        $setting = AiSetting::query()->where('key', 'default')->first();

        if ($setting !== null && ! $setting->is_enabled) {
            throw new RuntimeException('AI 问答服务已在后台停用。');
        }

        $baseUrl = rtrim((string) ($setting?->base_url ?: config('ai.base_url')), '/');
        $apiKey = (string) ($setting?->api_key_encrypted ?: config('ai.api_key'));
        $model = (string) ($setting?->model ?: config('ai.model', 'gpt-5.4-mini'));
        $timeout = (int) config('ai.timeout', 30);

        if ($baseUrl === '' || $apiKey === '') {
            throw new RuntimeException('AI API 地址或密钥尚未配置。');
        }

        $systemPrompt = $overrideSystemPrompt ?? $setting?->system_prompt;
        $payloadMessages = $messages;
        if (filled($systemPrompt)) {
            array_unshift($payloadMessages, [
                'role' => 'system',
                'content' => (string) $systemPrompt,
            ]);
        }

        $response = Http::timeout($timeout)
            ->withToken($apiKey)
            ->acceptJson()
            ->post("{$baseUrl}/v1/chat/completions", [
                'model' => $model,
                'messages' => $payloadMessages,
                'temperature' => 0.2,
                'max_tokens' => (int) config('ai.max_tokens', 2400),
            ]);

        if ($response->failed()) {
            throw new RuntimeException("LLM API request failed ({$response->status()}): {$response->body()}");
        }

        /** @var array<string, mixed> $json */
        $json = $response->json() ?? [];
        $content = (string) ($json['choices'][0]['message']['content'] ?? '');

        if (trim($content) === '') {
            throw new RuntimeException('LLM API returned empty completion content.');
        }

        return [
            'content' => trim($content),
            'model' => (string) ($json['model'] ?? $model),
        ];
    }
}
