<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

final class PricingService
{
    /** @var array<string, array{id: string, provider: string, input_per_1m: float, output_per_1m: float}> */
    private array $models = [];

    public function __construct(?string $pricingPath = null)
    {
        $path = $pricingPath ?? dirname(__DIR__, 2) . '/pricing.json';
        if (!is_file($path)) {
            throw new RuntimeException("Pricing file not found: {$path}");
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException("Failed to read pricing file: {$path}");
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['models']) || !is_array($data['models'])) {
            throw new RuntimeException("Invalid pricing JSON structure in: {$path}");
        }

        foreach ($data['models'] as $model) {
            if (isset($model['id'])) {
                $this->models[(string) $model['id']] = [
                    'id' => (string) $model['id'],
                    'provider' => (string) ($model['provider'] ?? ''),
                    'input_per_1m' => (float) ($model['input_per_1m'] ?? 0.0),
                    'output_per_1m' => (float) ($model['output_per_1m'] ?? 0.0),
                ];
            }
        }
    }

    public function calculateCostUsd(string $modelId, int $inTokens, int $outTokens): float
    {
        if (!isset($this->models[$modelId])) {
            return 0.0;
        }

        $m = $this->models[$modelId];
        $inCost = ($inTokens / 1_000_000) * $m['input_per_1m'];
        $outCost = ($outTokens / 1_000_000) * $m['output_per_1m'];

        return round($inCost + $outCost, 8);
    }

    public function hasModel(string $modelId): bool
    {
        return isset($this->models[$modelId]);
    }
}
