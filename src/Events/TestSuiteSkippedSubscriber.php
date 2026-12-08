<?php

declare(strict_types=1);

namespace Qase\PHPUnitReporter\Events;

use PHPUnit\Event\TestSuite\Skipped;
use PHPUnit\Event\TestSuite\SkippedSubscriber;
use Qase\PHPUnitReporter\QaseReporter;

final class TestSuiteSkippedSubscriber implements SkippedSubscriber
{
    public function __construct(private readonly QaseReporter $reporter)
    {
    }

    public function notify(Skipped $event): void
    {
        $this->reporter->skipTests($event->testSuite()->tests(), $event->message());
    }
}
