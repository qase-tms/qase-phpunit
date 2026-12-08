<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Qase\PHPUnitReporter\Attributes\QaseId;

class BeforeClassSkippedTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        self::markTestSkipped('Feature flag is off');
    }

    #[QaseId(52)]
    public function testGuarded(): void
    {
        $this->assertTrue(true);
    }
}
