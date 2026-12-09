<?php

declare(strict_types=1);

namespace Tests;

use Closure;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Code\TestMethodBuilder;
use PHPUnit\Event\Code\ThrowableBuilder;
use PHPUnit\Event\Test\MarkedIncomplete;
use PHPUnit\Framework\IncompleteTestError;
use PHPUnit\Framework\TestCase;
use Qase\PHPUnitReporter\Events\TestMarkedIncompleteSubscriber;
use Qase\PHPUnitReporter\QaseReporterInterface;
use ReflectionClass;

class TestMarkedIncompleteSubscriberTest extends TestCase
{
    public function testIncompleteTestIsFailedByDefault(): void
    {
        $this->assertSame('failed', $this->statusFor(new TestMarkedIncompleteSubscriber($reporter = $this->reporter()), $reporter));
    }

    public function testIncompleteTestIsSkippedWhenTheOptionIsOn(): void
    {
        $this->assertSame('skipped', $this->statusFor(new TestMarkedIncompleteSubscriber($reporter = $this->reporter(), true), $reporter));
    }

    private function statusFor(TestMarkedIncompleteSubscriber $subscriber, object $reporter): string
    {
        // The event's telemetry is irrelevant here and its constructor differs between PHPUnit versions
        $event = (new ReflectionClass(MarkedIncomplete::class))->newInstanceWithoutConstructor();
        $test = TestMethodBuilder::fromTestCase($this);
        $throwable = ThrowableBuilder::from(new IncompleteTestError('later'));
        Closure::bind(function () use ($test, $throwable): void {
            $this->test = $test;
            $this->throwable = $throwable;
        }, $event, MarkedIncomplete::class)();

        $subscriber->notify($event);

        return $reporter->status;
    }

    private function reporter(): object
    {
        return new class implements QaseReporterInterface {
            public ?string $status = null;

            public function startTestRun(): void {}

            public function completeTestRun(): void {}

            public function startTest(TestMethod $test): void {}

            public function updateStatus(TestMethod $test, string $status, ?string $message = null, ?string $stackTrace = null): void
            {
                $this->status = $status;
            }

            public function completeTest(TestMethod $test): void {}
        };
    }
}
