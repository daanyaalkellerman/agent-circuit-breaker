<?php

declare(strict_types=1);

namespace App;

final class BreakerEngine
{
    public function __construct(
        private readonly ?PricingService $pricing = null
    ) {
    }

    /**
     * Evaluate circuit-breaker rules against request context & telemetry.
     *
     * @param array{
     *   model_id: string,
     *   prompt_tokens?: int,
     *   est_output_tokens?: int,
     *   tags?: string[],
     *   recent_tool_hashes?: string[],
     *   rolling_5m_spend_usd?: float,
     *   recent_errors_60s?: int[]
     * } $context
     * @param array{
     *   loop_detector?: array{enabled?: bool, threshold?: int},
     *   velocity_cap?: array{enabled?: bool, limit_usd?: float},
     *   context_bloat?: array{enabled?: bool, max_tokens?: int, action?: string, target_model_id?: string},
     *   error_storm?: array{enabled?: bool, threshold?: int},
     *   model_downgrade?: array{enabled?: bool, flagship_models?: string[], target_model_id?: string}
     * } $rules
     * @return object{
     *   allowed: bool,
     *   action: string,
     *   rule: ?string,
     *   reason: ?string,
     *   targetModelId: string,
     *   savedUsdEst: float
     * }
     */
    public function evaluate(array $context, array $rules): object
    {
        $modelId = (string) ($context['model_id'] ?? '');
        $promptTokens = (int) ($context['prompt_tokens'] ?? 0);
        $estOutTokens = (int) ($context['est_output_tokens'] ?? 500);

        // 1. loop_detector: same tool_hash >= N consecutive calls
        $loopRule = $rules['loop_detector'] ?? [];
        if (($loopRule['enabled'] ?? true) === true) {
            $threshold = (int) ($loopRule['threshold'] ?? 3);
            $hashes = $context['recent_tool_hashes'] ?? [];
            if ($threshold > 0 && count($hashes) >= $threshold) {
                $tail = array_slice($hashes, -$threshold);
                if (count(array_unique($tail)) === 1 && $tail[0] !== '') {
                    return $this->decision(
                        allowed: false,
                        action: 'block',
                        rule: 'loop_detector',
                        reason: "Detected {$threshold} consecutive identical tool calls ({$tail[0]}).",
                        targetModelId: $modelId,
                        savedUsdEst: $this->estimateCost($modelId, $promptTokens, $estOutTokens)
                    );
                }
            }
        }

        // 2. velocity_cap: rolling 5m USD spend > limit
        $velRule = $rules['velocity_cap'] ?? [];
        if (($velRule['enabled'] ?? true) === true) {
            $limitUsd = (float) ($velRule['limit_usd'] ?? 5.0);
            $spend5m = (float) ($context['rolling_5m_spend_usd'] ?? 0.0);
            if ($spend5m > $limitUsd) {
                return $this->decision(
                    allowed: false,
                    action: 'block',
                    rule: 'velocity_cap',
                    reason: sprintf('Rolling 5m spend ($%.4f) exceeds cap ($%.4f).', $spend5m, $limitUsd),
                    targetModelId: $modelId,
                    savedUsdEst: $this->estimateCost($modelId, $promptTokens, $estOutTokens)
                );
            }
        }

        // 3. error_storm: N consecutive 429/500 in 60s -> cooldown
        $errRule = $rules['error_storm'] ?? [];
        if (($errRule['enabled'] ?? true) === true) {
            $threshold = (int) ($errRule['threshold'] ?? 3);
            $errors = $context['recent_errors_60s'] ?? [];
            if ($threshold > 0 && count($errors) >= $threshold) {
                $tail = array_slice($errors, -$threshold);
                $allStorm = true;
                foreach ($tail as $code) {
                    if (!in_array((int) $code, [429, 500], true)) {
                        $allStorm = false;
                        break;
                    }
                }
                if ($allStorm) {
                    return $this->decision(
                        allowed: false,
                        action: 'cooldown',
                        rule: 'error_storm',
                        reason: "Detected {$threshold} consecutive 429/500 errors in 60s; entering cooldown.",
                        targetModelId: $modelId,
                        savedUsdEst: $this->estimateCost($modelId, $promptTokens, $estOutTokens)
                    );
                }
            }
        }

        // 4. context_bloat: prompt_tokens > limit -> block or downgrade
        $bloatRule = $rules['context_bloat'] ?? [];
        if (($bloatRule['enabled'] ?? true) === true) {
            $maxTokens = (int) ($bloatRule['max_tokens'] ?? 32000);
            if ($promptTokens > $maxTokens) {
                $action = ($bloatRule['action'] ?? 'block') === 'downgrade' ? 'downgrade' : 'block';
                $target = $action === 'downgrade'
                    ? (string) ($bloatRule['target_model_id'] ?? 'gemini-2.5-flash-lite')
                    : $modelId;

                $saved = $action === 'downgrade'
                    ? max(0.0, $this->estimateCost($modelId, $promptTokens, $estOutTokens) - $this->estimateCost($target, $promptTokens, $estOutTokens))
                    : $this->estimateCost($modelId, $promptTokens, $estOutTokens);

                return $this->decision(
                    allowed: $action === 'downgrade',
                    action: $action,
                    rule: 'context_bloat',
                    reason: "Prompt tokens ({$promptTokens}) exceed limit ({$maxTokens}).",
                    targetModelId: $target,
                    savedUsdEst: $saved
                );
            }
        }

        // 5. model_downgrade: tag `routine` on flagship -> reroute to budget modelId
        $downRule = $rules['model_downgrade'] ?? [];
        if (($downRule['enabled'] ?? true) === true) {
            $tags = $context['tags'] ?? [];
            $flagships = $downRule['flagship_models'] ?? ['gpt-6.3-astra', 'claude-fable-5.2'];
            $target = (string) ($downRule['target_model_id'] ?? 'gemini-2.5-flash-lite');

            if (in_array('routine', $tags, true) && in_array($modelId, $flagships, true) && $modelId !== $target) {
                $saved = max(
                    0.0,
                    $this->estimateCost($modelId, $promptTokens, $estOutTokens)
                    - $this->estimateCost($target, $promptTokens, $estOutTokens)
                );

                return $this->decision(
                    allowed: true,
                    action: 'downgrade',
                    rule: 'model_downgrade',
                    reason: "Routine tag on flagship model ({$modelId}); rerouted to {$target}.",
                    targetModelId: $target,
                    savedUsdEst: $saved
                );
            }
        }

        return $this->decision(
            allowed: true,
            action: 'allow',
            rule: null,
            reason: null,
            targetModelId: $modelId,
            savedUsdEst: 0.0
        );
    }

    private function estimateCost(string $modelId, int $inTokens, int $outTokens): float
    {
        if ($this->pricing === null) {
            return 0.0;
        }

        return $this->pricing->calculateCostUsd($modelId, $inTokens, $outTokens);
    }

    private function decision(
        bool $allowed,
        string $action,
        ?string $rule,
        ?string $reason,
        string $targetModelId,
        float $savedUsdEst
    ): object {
        return (object) [
            'allowed' => $allowed,
            'action' => $action,
            'rule' => $rule,
            'reason' => $reason,
            'targetModelId' => $targetModelId,
            'savedUsdEst' => round($savedUsdEst, 8),
        ];
    }
}
