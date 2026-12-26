<?php

declare(strict_types=1);

namespace App;

final class MockUpstream
{
    /**
     * @param array<string, mixed> $requestBody
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string>, body: array<string, mixed>}
     */
    public function handle(array $requestBody = [], array $headers = []): array
    {
        $scenario = $this->resolveScenario($requestBody, $headers);
        $model = (string) ($requestBody['model'] ?? 'gpt-4o-mini');

        if ($scenario === 'rate_limit_storm') {
            return [
                'status' => 429,
                'headers' => ['Retry-After' => '2'],
                'body' => [
                    'error' => [
                        'message' => 'Rate limit reached for requests (mock rate_limit_storm).',
                        'type' => 'rate_limit_error',
                        'code' => 'rate_limit_exceeded',
                    ],
                ],
            ];
        }

        if ($scenario === 'runaway_loop') {
            return $this->ok($model, [
                'role' => 'assistant',
                'content' => null,
                'tool_calls' => [[
                    'id' => 'call_mock_loop_42',
                    'type' => 'function',
                    'function' => [
                        'name' => 'lookup_invoice',
                        'arguments' => '{"id":42}',
                    ],
                ]],
            ], 'tool_calls', 20000, 2000);
        }

        if ($scenario === 'price_hike') {
            return $this->ok($model, [
                'role' => 'assistant',
                'content' => 'Reviewed 6-turn support context; escalating billing adjustment.',
            ], 'stop', 48000, 1200);
        }

        return $this->ok($model, [
            'role' => 'assistant',
            'content' => 'OK (mock normal response).',
        ], 'stop', 120, 35);
    }

    /**
     * @param array<string, mixed> $requestBody
     * @param array<string, string> $headers
     */
    private function resolveScenario(array $requestBody, array $headers): string
    {
        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) === 'x-demo-scenario' && $value !== '') {
                return (string) $value;
            }
        }
        return (string) ($requestBody['x-demo-scenario'] ?? 'normal');
    }

    /**
     * @param array<string, mixed> $message
     * @return array{status: int, headers: array<string, string>, body: array<string, mixed>}
     */
    private function ok(string $model, array $message, string $finishReason, int $inTokens, int $outTokens): array
    {
        return [
            'status' => 200,
            'headers' => [],
            'body' => [
                'id' => 'chatcmpl-mock-' . substr(md5($model . $finishReason . $inTokens), 0, 8),
                'object' => 'chat.completion',
                'created' => time(),
                'model' => $model,
                'choices' => [[
                    'index' => 0,
                    'message' => $message,
                    'finish_reason' => $finishReason,
                ]],
                'usage' => [
                    'prompt_tokens' => $inTokens,
                    'completion_tokens' => $outTokens,
                    'total_tokens' => $inTokens + $outTokens,
                ],
            ],
        ];
    }
}
