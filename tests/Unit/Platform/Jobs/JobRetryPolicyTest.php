<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Jobs;

use App\Platform\Jobs\Domain\JobRetryPolicy;
use PHPUnit\Framework\TestCase;

final class JobRetryPolicyTest extends TestCase
{
    public function testBackoffIsExponentialAndBounded(): void
    {
        $policy = new JobRetryPolicy();
        self::assertSame(15, $policy->delaySeconds(1));
        self::assertSame(30, $policy->delaySeconds(2));
        self::assertSame(60, $policy->delaySeconds(3));
        self::assertSame(3600, $policy->delaySeconds(20));
        self::assertSame(15, $policy->delaySeconds(0));
    }

    public function testRetryLimitCannotExceedConfiguredHardCap(): void
    {
        $policy = new JobRetryPolicy();
        self::assertTrue($policy->shouldRetry(4, 5));
        self::assertFalse($policy->shouldRetry(5, 5));
        self::assertFalse($policy->shouldRetry(8, 99));
        self::assertFalse($policy->shouldRetry(1, 0));
    }
}
