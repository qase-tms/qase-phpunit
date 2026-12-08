<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Qase\PHPUnitReporter\Attributes\QaseId;

class BeforeClassErrorTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        throw new RuntimeException('Fixture database is unavailable');
    }

    #[QaseId(50)]
    public function testFirst(): void
    {
        $this->assertTrue(true);
    }

    #[QaseId(51)]
    public function testSecond(): void
    {
        $this->assertTrue(true);
    }
}
