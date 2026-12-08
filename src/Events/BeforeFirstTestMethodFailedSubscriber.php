<?php

declare(strict_types=1);

namespace Qase\PHPUnitReporter\Events;

use PHPUnit\Event\Test\BeforeFirstTestMethodFailed;
use PHPUnit\Event\Test\BeforeFirstTestMethodFailedSubscriber as PHPUnitSubscriber;
use Qase\PHPUnitReporter\QaseReporter;

final class BeforeFirstTestMethodFailedSubscriber implements PHPUnitSubscriber
{
    public function __construct(private readonly QaseReporter $reporter)
    {
    }

    public function notify(BeforeFirstTestMethodFailed $event): void
    {
        $throwable = $event->throwable();

        $this->reporter->failTestClass(
            $event->testClassName(),
            $event->calledMethod()->methodName(),
            'failed',
            $throwable->message(),
            $throwable->asString(),
        );
    }
}
