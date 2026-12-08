<?php

declare(strict_types=1);

namespace Qase\PHPUnitReporter;

use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use Qase\PhpCommons\Loggers\Logger;
use Qase\PhpCommons\Reporters\ReporterFactory;
use Qase\PHPUnitReporter\Attributes\AttributeParser;
use Qase\PHPUnitReporter\Attributes\AttributeReader;

final class QaseExtension implements Extension
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        // createLogger() honours the logging settings; commons before 2.1.24 does not have it
        $logger = method_exists(ReporterFactory::class, 'createLogger')
            ? ReporterFactory::createLogger()
            : new Logger();
        $coreReporter = ReporterFactory::create("phpunit/phpunit", "qase/phpunit-reporter");
        $attributeReader = new AttributeReader();
        $attributeParser = new AttributeParser($logger, $attributeReader);

        $reporter = QaseReporter::getInstance($attributeParser, $coreReporter);
        
        $subscribers = [
            new Events\TestRunnerStartedSubscriber($reporter),
            new Events\TestSuiteStartedSubscriber($reporter),
            new Events\TestSuiteFinishedSubscriber($reporter),
            new Events\TestSuiteSkippedSubscriber($reporter),
            new Events\BeforeFirstTestMethodErroredSubscriber($reporter),
            new Events\TestPreparedSubscriber($reporter),
            new Events\TestPassedSubscriber($reporter),
            new Events\TestFailedSubscriber($reporter),
            new Events\TestErroredSubscriber($reporter),
            new Events\TestSkippedSubscriber($reporter),
            new Events\TestMarkedIncompleteSubscriber($reporter),
            new Events\TestConsideredRiskySubscriber($reporter),
            new Events\TestWarningTriggeredSubscriber($reporter),
            new Events\TestFinishedSubscriber($reporter),
            new Events\TestRunnerFinishedSubscriber($reporter),
        ];

        // PreparationErrored is available in PHPUnit 11.4+/12+
        if (interface_exists(\PHPUnit\Event\Test\PreparationErroredSubscriber::class)) {
            $subscribers[] = new Events\TestPreparationErroredSubscriber($reporter);
        }

        // PHPUnit 12+ reports an assertion failure in setUpBeforeClass() as a separate event
        if (interface_exists(\PHPUnit\Event\Test\BeforeFirstTestMethodFailedSubscriber::class)) {
            $subscribers[] = new Events\BeforeFirstTestMethodFailedSubscriber($reporter);
        }

        $facade->registerSubscribers(...$subscribers);
    }
}
