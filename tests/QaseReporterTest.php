<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Event\Code\TestCollection;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Code\TestMethodBuilder;
use PHPUnit\Framework\TestCase;
use Qase\PhpCommons\Interfaces\ReporterInterface;
use Qase\PhpCommons\Models\Result;
use Qase\PHPUnitReporter\Attributes\AttributeParserInterface;
use Qase\PHPUnitReporter\Models\Metadata;
use Qase\PHPUnitReporter\QaseReporter;
use ReflectionClass;

class QaseReporterTest extends TestCase
{
    private RecordingReporter $core;
    private QaseReporter $reporter;

    protected function setUp(): void
    {
        // A fresh instance per test: getInstance() would hand back the shared singleton
        $class = new ReflectionClass(QaseReporter::class);
        $this->reporter = $class->newInstanceWithoutConstructor();
        $this->core = new RecordingReporter();
        $constructor = $class->getConstructor();
        $constructor->invoke($this->reporter, new EmptyAttributeParser(), $this->core);
    }

    public function testFailedBeforeClassHookReportsEveryTestOfTheClass(): void
    {
        $tests = [$this->testMethod('testA'), $this->testMethod('testB')];
        $this->reporter->registerTestClass(HookFixtureTest::class, TestCollection::fromArray($tests));

        $this->reporter->failTestClass(HookFixtureTest::class, 'setUpBeforeClass', 'invalid', 'db is down', 'trace');

        $this->assertCount(2, $this->core->results);
        foreach ($this->core->results as $result) {
            $this->assertSame('invalid', $result->execution->getStatus());
            $this->assertStringContainsString('setUpBeforeClass() failed: db is down', $result->message);
            $this->assertSame('trace', $result->execution->getStackTrace());
        }
        $this->assertSame(['testA', 'testB'], array_map(fn(Result $r) => $r->title, $this->core->results));
    }

    public function testFailedBeforeClassHookForUnknownClassReportsNothing(): void
    {
        $this->reporter->failTestClass('UnknownTest', 'setUpBeforeClass', 'failed', 'boom', 'trace');

        $this->assertSame([], $this->core->results);
    }

    public function testFinishedClassIsNotReportedAgainByALaterHookFailure(): void
    {
        $tests = [$this->testMethod('testA')];
        $this->reporter->registerTestClass(HookFixtureTest::class, TestCollection::fromArray($tests));
        $this->reporter->forgetTestClass(HookFixtureTest::class);

        $this->reporter->failTestClass(HookFixtureTest::class, 'setUpBeforeClass', 'failed', 'boom', 'trace');

        $this->assertSame([], $this->core->results);
    }

    public function testSkippedSuiteReportsItsTestsAsSkipped(): void
    {
        $tests = [$this->testMethod('testA'), $this->testMethod('testB')];

        $this->reporter->skipTests(TestCollection::fromArray($tests), 'no database');

        $this->assertCount(2, $this->core->results);
        foreach ($this->core->results as $result) {
            $this->assertSame('skipped', $result->execution->getStatus());
            $this->assertStringContainsString('no database', $result->message);
        }
    }

    public function testAlreadyReportedTestIsNotReportedTwice(): void
    {
        $test = $this->testMethod('testA');
        $this->reporter->startTest($test);
        $this->reporter->updateStatus($test, 'passed');
        $this->reporter->completeTest($test);

        $this->reporter->skipTests(TestCollection::fromArray([$test]), 'late skip');

        $this->assertCount(1, $this->core->results);
        $this->assertSame('passed', $this->core->results[0]->execution->getStatus());
    }

    public function testContentAttachmentWithoutContentIsIgnored(): void
    {
        $test = $this->testMethod('testA');
        $this->reporter->startTest($test);

        $this->reporter->addAttachment((object)['title' => 'empty']);
        $this->reporter->addAttachment((object)['title' => 'array', 'content' => ['a']]);
        $this->reporter->completeTest($test);

        $this->assertSame([], $this->core->results[0]->attachments);
    }

    public function testContentAttachmentWithScalarContentIsKept(): void
    {
        $test = $this->testMethod('testA');
        $this->reporter->startTest($test);

        $this->reporter->addAttachment((object)['title' => 'count', 'content' => 42, 'mime' => 'text/plain']);
        $this->reporter->completeTest($test);

        $this->assertCount(1, $this->core->results[0]->attachments);
        $this->assertSame('42', $this->core->results[0]->attachments[0]->content);
    }

    private function testMethod(string $name): TestMethod
    {
        return TestMethodBuilder::fromTestCase(new HookFixtureTest($name));
    }
}

final class HookFixtureTest extends TestCase
{
    public function testA(): void
    {
    }

    public function testB(): void
    {
    }
}

final class RecordingReporter implements ReporterInterface
{
    /** @var list<Result> */
    public array $results = [];

    public function startRun(): void
    {
    }

    public function completeRun(): void
    {
    }

    public function sendResults(): void
    {
    }

    public function addResult(Result $result): void
    {
        $this->results[] = $result;
    }
}

final class EmptyAttributeParser implements AttributeParserInterface
{
    public function parseAttribute(string $className, string $methodName): Metadata
    {
        return new Metadata();
    }
}
