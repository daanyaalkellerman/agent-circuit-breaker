<?php

declare(strict_types=1);

namespace Tests;

use App\BreakerEngine;
use App\PricingService;
use PHPUnit\Framework\TestCase;

final class BreakerEngineTest extends TestCase
{
    private function createTempPricingFile(array $models): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pricing_');
        self::assertIsString($path);
        file_put_contents($path, json_encode(['models' => $models], JSON_THROW_ON_ERROR));

        return $path;
    }

    public function testDec2026VsJan2027Gemini38FlashCostMath(): void
    {
        $dec2026Path = $this->createTempPricingFile([
            [
                'id' => 'gemini-3.8-flash',
                'provider' => 'google',
                'input_per_1m' => 0.15,
                'output_per_1m' => 0.60,
            ],
        ]);
        $jan2027Path = $this->createTempPricingFile([
            [
                'id' => 'gemini-3.8-flash',
                'provider' => 'google',
                'input_per_1m' => 0.10,
                'output_per_1m' => 0.40,
            ],
        ]);

        try {
            $decPricing = new PricingService($dec2026Path);
            $janPricing = new PricingService($jan2027Path);

            // 500,000 input tokens + 250,000 output tokens
            // Dec 2026: (0.5 * 0.15) + (0.25 * 0.60) = 0.075 + 0.15 = 0.225
            // Jan 2027: (0.5 * 0.10) + (0.25 * 0.40) = 0.050 + 0.10 = 0.150
            $decCost = $decPricing->calculateCostUsd('gemini-3.8-flash', 500_000, 250_000);
            $janCost = $janPricing->calculateCostUsd('gemini-3.8-flash', 500_000, 250_000);

            self::assertSame(0.225, $decCost);
            self::assertSame(0.15, $janCost);
            self::assertGreaterThan($janCost, $decCost);
        } finally {
            @unlink($dec2026Path);
            @unlink($jan2027Path);
        }
    }

    public function testCleanPassThrough(): void
    {
        $engine = new BreakerEngine();
        $decision = $engine->evaluate(
            [
                'model_id' => 'gemini-3.8-flash',
                'prompt_tokens' => 1000,
                'est_output_tokens' => 200,
                'tags' => ['interactive'],
                'recent_tool_hashes' => ['h1', 'h2', 'h3'],
                'rolling_5m_spend_usd' => 1.25,
                'recent_errors_60s' => [200, 429],
            ],
            [
                'loop_detector' => ['enabled' => true, 'threshold' => 3],
                'velocity_cap' => ['enabled' => true, 'limit_usd' => 5.0],
                'error_storm' => ['enabled' => true, 'threshold' => 3],
                'context_bloat' => ['enabled' => true, 'max_tokens' => 32000],
                'model_downgrade' => ['enabled' => true],
            ]
        );

        self::assertTrue($decision->allowed);
        self::assertSame('allow', $decision->action);
        self::assertNull($decision->rule);
        self::assertNull($decision->reason);
        self::assertSame('gemini-3.8-flash', $decision->targetModelId);
        self::assertSame(0.0, $decision->savedUsdEst);
    }

    public function testExactBoundaryThresholdSpendEqualsCapAllows(): void
    {
        $engine = new BreakerEngine();
        $decision = $engine->evaluate(
            [
                'model_id' => 'gemini-3.8-flash',
                'prompt_tokens' => 1000,
                'rolling_5m_spend_usd' => 5.0,
            ],
            [
                'velocity_cap' => ['enabled' => true, 'limit_usd' => 5.0],
            ]
        );

        self::assertTrue($decision->allowed);
        self::assertSame('allow', $decision->action);
        self::assertNull($decision->rule);
    }

    public function testLoopDetectorTrips(): void
    {
        $engine = new BreakerEngine();
        $decision = $engine->evaluate(
            [
                'model_id' => 'gemini-3.8-flash',
                'recent_tool_hashes' => ['a', 'dup', 'dup', 'dup'],
            ],
            [
                'loop_detector' => ['enabled' => true, 'threshold' => 3],
            ]
        );

        self::assertFalse($decision->allowed);
        self::assertSame('block', $decision->action);
        self::assertSame('loop_detector', $decision->rule);
    }

    public function testVelocityCapTrips(): void
    {
        $engine = new BreakerEngine();
        $decision = $engine->evaluate(
            [
                'model_id' => 'gemini-3.8-flash',
                'rolling_5m_spend_usd' => 5.01,
            ],
            [
                'velocity_cap' => ['enabled' => true, 'limit_usd' => 5.0],
            ]
        );

        self::assertFalse($decision->allowed);
        self::assertSame('block', $decision->action);
        self::assertSame('velocity_cap', $decision->rule);
    }

    public function testErrorStormTrips(): void
    {
        $engine = new BreakerEngine();
        $decision = $engine->evaluate(
            [
                'model_id' => 'gemini-3.8-flash',
                'recent_errors_60s' => [429, 500, 429],
            ],
            [
                'error_storm' => ['enabled' => true, 'threshold' => 3],
            ]
        );

        self::assertFalse($decision->allowed);
        self::assertSame('cooldown', $decision->action);
        self::assertSame('error_storm', $decision->rule);
    }

    public function testContextBloatTrips(): void
    {
        $engine = new BreakerEngine();
        $decision = $engine->evaluate(
            [
                'model_id' => 'gemini-3.8-flash',
                'prompt_tokens' => 32001,
            ],
            [
                'context_bloat' => ['enabled' => true, 'max_tokens' => 32000, 'action' => 'block'],
            ]
        );

        self::assertFalse($decision->allowed);
        self::assertSame('block', $decision->action);
        self::assertSame('context_bloat', $decision->rule);
    }

    public function testModelDowngradeTrips(): void
    {
        $engine = new BreakerEngine();
        $decision = $engine->evaluate(
            [
                'model_id' => 'gpt-6.3-astra',
                'tags' => ['routine'],
            ],
            [
                'model_downgrade' => [
                    'enabled' => true,
                    'flagship_models' => ['gpt-6.3-astra', 'claude-fable-5.2'],
                    'target_model_id' => 'gemini-2.5-flash-lite',
                ],
            ]
        );

        self::assertTrue($decision->allowed);
        self::assertSame('downgrade', $decision->action);
        self::assertSame('model_downgrade', $decision->rule);
        self::assertSame('gemini-2.5-flash-lite', $decision->targetModelId);
    }
}
