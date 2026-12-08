<?php

declare(strict_types=1);

namespace Qase\PHPUnitReporter\Events;

use PHPUnit\Event\Test\BeforeFirstTestMethodErrored;
use PHPUnit\Event\Test\BeforeFirstTestMethodErroredSubscriber as PHPUnitSubscriber;
use Qase\PHPUnitReporter\QaseReporter;
use Qase\PHPUnitReporter\StatusDetector;

final class BeforeFirstTestMethodErroredSubscriber implements PHPUnitSubscriber
{
    public function __construct(private readonly QaseReporter $reporter)
    {
    }

    public function notify(BeforeFirstTestMethodErrored $event): void
    {
        $throwable = $event->throwable();

        $this->reporter->failTestClass(
            $event->testClassName(),
            $event->calledMethod()->methodName(),
            StatusDetector::getStatusForFailure($throwable),
            $throwable->message(),
            $throwable->asString(),
        );
    }
}
