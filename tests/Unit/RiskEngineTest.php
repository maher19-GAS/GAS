<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\DataTransferObjects\DeviceContext;
use App\Services\Orchestration\RiskEngine;
use PHPUnit\Framework\TestCase;

final class RiskEngineTest extends TestCase
{
    private RiskEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new RiskEngine();
    }

    public function test_clean_request_has_low_score(): void
    {
        $context = new DeviceContext(
            ip: '8.8.8.8',
            deviceInfo: ['platform' => 'iOS'],
            sessionId: null,
            recaptchaScore: 0.9,
            fingerprint: 'fp-clean',
        );

        $assessment = $this->engine->assessPreAuth($context);

        $this->assertLessThan(50, $assessment->score);
    }

    public function test_bot_platform_and_low_captcha_are_high_risk(): void
    {
        $context = new DeviceContext(
            ip: '0.0.0.0',
            deviceInfo: ['platform' => 'headless-bot'],
            sessionId: null,
            recaptchaScore: 0.1,
            fingerprint: null,
        );

        $assessment = $this->engine->assessPreAuth($context);

        $this->assertGreaterThanOrEqual(80, $assessment->score);
        $this->assertTrue($assessment->shouldBlock(80));
    }

    public function test_client_hash_is_deterministic(): void
    {
        $context = new DeviceContext('8.8.8.8', [], null, null, 'fp-x');

        $this->assertSame(
            $this->engine->clientHash($context),
            $this->engine->clientHash($context),
        );
    }
}
