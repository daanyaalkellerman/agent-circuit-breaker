<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\BreakerEngine;
use App\MockUpstream;
use App\PricingService;
use App\Storage;

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Demo-Scenario, X-Upstream-Url, X-Upstream-Key');
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

function jsonResponse(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function requestHeaders(): array
{
    if (function_exists('getallheaders')) {
        $h = getallheaders();
        if (is_array($h)) {
            return $h;
        }
    }
    $headers = [];
    foreach ($_SERVER as $k => $v) {
        if (str_starts_with($k, 'HTTP_')) {
            $name = str_replace('_', '-', substr($k, 5));
            $headers[$name] = (string) $v;
        }
    }
    return $headers;
}

function computeToolHash(array $body): ?string
{
    $tools = $body['tools'] ?? $body['tool_calls'] ?? null;
    if ($tools !== null) {
        return hash('sha256', json_encode($tools, JSON_UNESCAPED_SLASHES));
    }
    $messages = $body['messages'] ?? null;
    if (is_array($messages) && $messages !== []) {
        $last = end($messages);
        if (is_array($last) && isset($last['tool_calls'])) {
            return hash('sha256', json_encode($last['tool_calls'], JSON_UNESCAPED_SLASHES));
        }
    }
    return null;
}

function estimatePromptTokens(array $body): int
{
    if (isset($body['prompt_tokens'])) {
        return (int) $body['prompt_tokens'];
    }
    $messages = $body['messages'] ?? [];
    if (!is_array($messages) || $messages === []) {
        return 0;
    }
    $chars = strlen((string) json_encode($messages, JSON_UNESCAPED_SLASHES));
    return max(1, (int) ceil($chars / 4));
}

function forwardByok(array $body, array $headers): array
{
    $url = getenv('UPSTREAM_URL') ?: 'https://api.openai.com/v1/chat/completions';
    $apiKey = getenv('UPSTREAM_API_KEY') ?: '';

    foreach ($headers as $k => $v) {
        $lk = strtolower((string) $k);
        if ($lk === 'x-upstream-url' && $v !== '') {
            $url = (string) $v;
        } elseif ($lk === 'authorization' && $v !== '' && $apiKey === '') {
            $apiKey = preg_replace('/^Bearer\s+/i', '', (string) $v) ?: '';
        } elseif ($lk === 'x-upstream-key' && $v !== '') {
            $apiKey = (string) $v;
        }
    }

    $ch = curl_init($url);
    $reqHeaders = ['Content-Type: application/json'];
    if ($apiKey !== '') {
        $reqHeaders[] = 'Authorization: Bearer ' . $apiKey;
    }

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $reqHeaders,
        CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT        => 60,
    ]);

    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $status === 0) {
        return [
            'status' => 502,
            'body'   => ['error' => ['message' => 'Upstream request failed: ' . $err]],
        ];
    }

    $decoded = json_decode($raw, true);
    return [
        'status' => $status,
        'body'   => is_array($decoded) ? $decoded : ['raw' => $raw],
    ];
}

try {
    if ($method === 'GET' && $path === '/health') {
        jsonResponse(200, [
            'status'        => 'ok',
            'upstream_mode' => getenv('UPSTREAM_MODE') ?: 'mock',
        ]);
    }

    $storage = Storage::fromEnv();

    if ($path === '/api/rules') {
        if ($method === 'GET') {
            jsonResponse(200, ['rules' => $storage->getRules()]);
        }
        if ($method === 'PUT') {
            $body = readJsonBody();
            $rules = isset($body['rules']) && is_array($body['rules']) ? $body['rules'] : $body;
            $storage->saveRules($rules);
            jsonResponse(200, ['rules' => $storage->getRules()]);
        }
    }

    if ($method === 'GET' && $path === '/api/logs') {
        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 50;
        jsonResponse(200, ['logs' => $storage->listLogs($limit)]);
    }

    if ($method === 'GET' && $path === '/api/trips') {
        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 50;
        jsonResponse(200, ['trips' => $storage->listTrips($limit)]);
    }

    if ($method === 'POST' && $path === '/v1/chat/completions') {
        $start = microtime(true);
        $body = readJsonBody();
        $headers = requestHeaders();

        $modelId = (string) ($body['model'] ?? 'gpt-4o-mini');
        $promptTokens = estimatePromptTokens($body);
        $estOutTokens = (int) ($body['max_tokens'] ?? 500);
        $toolHash = computeToolHash($body);

        $pricing = new PricingService();
        $estCostUsd = $pricing->calculateCostUsd($modelId, $promptTokens, $estOutTokens);

        $rules = $storage->getRules();
        $state = $storage->getRecentState();

        $recentHashes = $state['recent_tool_hashes'];
        if ($toolHash !== null && $toolHash !== '') {
            $recentHashes[] = $toolHash;
        }

        $context = [
            'model_id'             => $modelId,
            'prompt_tokens'        => $promptTokens,
            'est_output_tokens'    => $estOutTokens,
            'tags'                 => is_array($body['tags'] ?? null) ? $body['tags'] : [],
            'recent_tool_hashes'   => $recentHashes,
            'rolling_5m_spend_usd' => $state['rolling_5m_spend_usd'],
            'recent_errors_60s'    => $state['recent_errors_60s'],
            'est_cost_usd'         => $estCostUsd,
        ];

        $engine = new BreakerEngine($pricing);
        $decision = $engine->evaluate($context, $rules);

        if (!$decision->allowed) {
            $storage->insertTripEvent([
                'rule_name'     => (string) $decision->rule,
                'reason'        => (string) $decision->reason,
                'saved_usd_est' => (float) $decision->savedUsdEst,
                'payload'       => [
                    'model_id'     => $modelId,
                    'tool_hash'    => $toolHash,
                    'est_cost_usd' => $estCostUsd,
                    'action'       => $decision->action,
                ],
            ]);

            jsonResponse(429, [
                'error' => [
                    'message' => $decision->reason,
                    'type'    => 'circuit_breaker_tripped',
                    'code'    => $decision->rule,
                ],
                'breaker' => [
                    'allowed'         => false,
                    'action'          => $decision->action,
                    'rule'            => $decision->rule,
                    'reason'          => $decision->reason,
                    'target_model_id' => $decision->targetModelId,
                    'saved_usd_est'   => $decision->savedUsdEst,
                ],
            ]);
        }

        if ($decision->targetModelId !== '' && $decision->targetModelId !== $modelId) {
            $body['model'] = $decision->targetModelId;
            $modelId = $decision->targetModelId;
        }

        $upstreamMode = strtolower((string) (getenv('UPSTREAM_MODE') ?: 'mock'));
        if ($upstreamMode === 'byok') {
            $res = forwardByok($body, $headers);
        } else {
            $res = (new MockUpstream())->handle($body, $headers);
        }

        $latencyMs = (int) round((microtime(true) - $start) * 1000);
        $usage = is_array($res['body']['usage'] ?? null) ? $res['body']['usage'] : [];
        $inTokens = (int) ($usage['prompt_tokens'] ?? $promptTokens);
        $outTokens = (int) ($usage['completion_tokens'] ?? 0);
        $actualCost = $pricing->calculateCostUsd($modelId, $inTokens, $outTokens);

        $storage->insertRequestLog([
            'model_id'          => $modelId,
            'prompt_tokens'     => $inTokens,
            'completion_tokens' => $outTokens,
            'cost_usd'          => $actualCost,
            'tool_hash'         => $toolHash,
            'status_code'       => (int) $res['status'],
            'latency_ms'        => $latencyMs,
            'upstream_mode'     => $upstreamMode,
        ]);

        jsonResponse((int) $res['status'], $res['body']);
    }

    jsonResponse(404, ['error' => ['message' => 'Not Found']]);
} catch (Throwable $e) {
    jsonResponse(500, ['error' => ['message' => $e->getMessage()]]);
}
