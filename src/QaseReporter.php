<?php

declare(strict_types=1);

namespace Qase\PHPUnitReporter;

use PHPUnit\Event\Code\TestCollection;
use PHPUnit\Event\Code\TestMethod;
use Qase\PhpCommons\Interfaces\ReporterInterface;
use Qase\PhpCommons\Models\Attachment;
use Qase\PhpCommons\Models\Result;
use Qase\PhpCommons\Utils\Signature;
use Qase\PHPUnitReporter\Attributes\AttributeParserInterface;

class QaseReporter implements QaseReporterInterface
{

    private static QaseReporter $instance;
    private array $testResults = [];
    private AttributeParserInterface $attributeParser;
    private ReporterInterface $reporter;
    private ?string $currentKey = null;
    private bool $runStarted = false;
    private array $reportedKeys = [];
    /** @var array<string, list<TestMethod>> */
    private array $classTests = [];

    private function __construct(AttributeParserInterface $attributeParser, ReporterInterface $reporter)
    {
        $this->attributeParser = $attributeParser;
        $this->reporter = $reporter;
    }

    public static function getInstance(AttributeParserInterface $attributeParser, ReporterInterface $reporter): QaseReporter
    {
        if (!isset(self::$instance)) {
            self::$instance = new QaseReporter($attributeParser, $reporter);
        }
        return self::$instance;
    }

    public static function getInstanceWithoutInit(): ?QaseReporter
    {
        return self::$instance;
    }

    public function startTestRun(): void
    {
        if ($this->runStarted) {
            return;
        }

        $this->reporter->startRun();
        $this->runStarted = true;

        register_shutdown_function(function () {
            $this->reporter->completeRun();
        });
    }

    public function completeTestRun(): void
    {
        // Report tests that never received a TestFinished event.
        // In PHPUnit 12, tests that error during setUp() may not dispatch
        // TestFinished, leaving results in $testResults but never sent.
        // Their execution time was already stamped by updateStatus().
        foreach ($this->testResults as $key => $result) {
            if (!isset($this->reportedKeys[$key])) {
                $this->reporter->addResult($result);
                $this->reportedKeys[$key] = true;
            }
        }

        // Results are flushed by completeRun() in the shutdown function.
        // We intentionally do NOT call sendResults() here because
        // FileReporter.sendResults() does not clear its buffer,
        // causing results to be written twice.
    }

    public function startTest(TestMethod $test): void
    {
        $key = $this->getTestKey($test);
        $this->currentKey = $key;

        $metadata = $this->attributeParser->parseAttribute($test->className(), $test->methodName());

        // Extract data provider parameters
        $dataProviderParams = $this->extractDataProviderParams($test);
        
        // Merge parameters: data provider params override static Parameter attributes
        $mergedParams = array_merge($metadata->parameters, $dataProviderParams);

        $testResult = new Result();

        if (!empty($metadata->qaseIds)) {
            $testResult->testOpsIds = $metadata->qaseIds;
        }

        if (empty($metadata->suites)) {
            $suites = explode('\\', $test->className());
            foreach ($suites as $suite) {
                $testResult->relations->addSuite($suite);
            }
        } else {
            foreach ($metadata->suites as $suite) {
                $testResult->relations->addSuite($suite);
            }
        }

        $testResult->fields = $metadata->fields;
        $testResult->tags = $metadata->tags;
        $testResult->params = $mergedParams;
        $testResult->signature = $this->createSignature($test, $metadata->qaseIds, $metadata->suites, $mergedParams);
        $testResult->execution->setThread($this->getThread());

        $testResult->title = $metadata->title ?? $test->methodName();

        $this->testResults[$key] = $testResult;
    }

    public function updateStatus(TestMethod $test, string $status, ?string $message = null, ?string $stackTrace = null): void
    {
        $key = $this->getTestKey($test);

        if (!isset($this->testResults[$key])) {
            $this->startTest($test);
        }

        $this->testResults[$key]->execution->setStatus($status);
        $this->testResults[$key]->execution->finish();
        $this->handleMessage($key, $message);

        if ($stackTrace) {
            $this->testResults[$key]->execution->setStackTrace($stackTrace);
        }
    }

    private function handleMessage(string $key, ?string $message): void
    {
        if ($message) {
            $this->testResults[$key]->message = $this->testResults[$key]->message . "\n" . $message . "\n";
        }
    }

    public function completeTest(TestMethod $test): void
    {
        $key = $this->getTestKey($test);

        if (!isset($this->testResults[$key])) {
            $this->startTest($test);
        }

        $this->testResults[$key]->execution->finish();

        $this->reporter->addResult($this->testResults[$key]);
        $this->reportedKeys[$key] = true;
    }

    public function registerTestClass(string $className, TestCollection $tests): void
    {
        $this->classTests[$className] = $this->testMethodsOf($tests);
    }

    public function forgetTestClass(string $className): void
    {
        unset($this->classTests[$className]);
    }

    /**
     * PHPUnit runs none of the class's tests once a before-class hook breaks,
     * so without this the whole class would be missing from the report.
     */
    public function failTestClass(string $className, string $hookName, string $status, string $message, string $stackTrace): void
    {
        $this->reportUnrunTests(
            $this->classTests[$className] ?? [],
            $status,
            sprintf('%s() failed: %s', $hookName, $message),
            $stackTrace,
        );

        $this->forgetTestClass($className);
    }

    public function skipTests(TestCollection $tests, string $message): void
    {
        $this->reportUnrunTests($this->testMethodsOf($tests), 'skipped', $message, null);
    }

    /**
     * @param list<TestMethod> $tests
     */
    private function reportUnrunTests(array $tests, string $status, string $message, ?string $stackTrace): void
    {
        foreach ($tests as $test) {
            if (isset($this->reportedKeys[$this->getTestKey($test)])) {
                continue;
            }

            $this->updateStatus($test, $status, $message, $stackTrace);
            $this->completeTest($test);
        }

        $this->currentKey = null;
    }

    /**
     * @return list<TestMethod>
     */
    private function testMethodsOf(TestCollection $tests): array
    {
        $methods = [];

        foreach ($tests as $test) {
            if ($test instanceof TestMethod) {
                $methods[] = $test;
            }
        }

        return $methods;
    }

    /**
     * Build a stable, deterministic key for a test invocation.
     *
     * Uses only native PHPUnit stable data (className, methodName, line
     * and the data set name exposed by the public testData() API).
     * This intentionally avoids reflection/invocation of the data
     * provider method here, because those can produce different
     * results between consecutive calls under paratest +
     * XDEBUG_MODE=coverage (or PHP 8.4 deprecations), which used to
     * cause the key computed in startTest() to differ from the key
     * computed later in updateStatus()/completeTest() and ended up
     * dereferencing a null Result/execution.
     */
    private function getTestKey(TestMethod $test): string
    {
        $baseKey = $test->className() . '::' . $test->methodName() . ':' . $test->line();

        try {
            $testData = $test->testData();
            if (method_exists($testData, 'hasDataFromDataProvider')
                && $testData->hasDataFromDataProvider()) {
                $dataSetName = $testData->dataFromDataProvider()->dataSetName();
                return $baseKey . '#' . $dataSetName;
            }
        } catch (\Throwable $e) {
            // Fall through to the base key.
        }

        return $baseKey;
    }

    private function createSignature(TestMethod $test, ?array $ids = null, ?array $suites = null, ?array $params = null): string
    {
        $finalSuites = [];
        if ($suites) {
            $finalSuites = $suites;
        } else {
            $suites = explode('\\', $test->className());
            foreach ($suites as $suite) {
                $finalSuites[] = $suite;
            }
        }

        $signature = Signature::generateSignature($ids, $finalSuites, $params);

        $dataSetName = $this->getCurrentDataSetName($test);
        if ($dataSetName !== null) {
            $signature .= '::' . $dataSetName;
        }

        return $signature;
    }

    private function getThread(): string
    {
        $token = getenv("TEST_TOKEN");
        if ($token !== false && $token !== "") {
            return (string) $token;
        }

        return "default";
    }

    public function addComment(string $message): void
    {
        if (!$this->currentKey) {
            return;
        }

        $this->testResults[$this->currentKey]->message = $this->testResults[$this->currentKey]->message . $message . "\n";
    }

    public function updateTitle(string $title): void
    {
        if (!$this->currentKey) {
            return;
        }

        $this->testResults[$this->currentKey]->title = $title;
    }

    public function addAttachment(mixed $input): void
    {
        if (!$this->currentKey) {
            return;
        }

        if (is_string($input)) {
            $this->testResults[$this->currentKey]->attachments[] = Attachment::createFileAttachment($input);
            return;
        }

        if (is_array($input)) {
            foreach ($input as $item) {
                if (is_string($item)) {
                    $this->testResults[$this->currentKey]->attachments[] = Attachment::createFileAttachment($item);
                }
            }

            return;
        }

        if (is_object($input)) {
            $data = (array)$input;
            $content = $data['content'] ?? null;

            // A broken attachment must never fail the user's test
            if (!is_scalar($content)) {
                return;
            }

            $this->testResults[$this->currentKey]->attachments[] = Attachment::createContentAttachment(
                (string)($data['title'] ?? 'attachment'),
                (string)$content,
                isset($data['mime']) ? (string)$data['mime'] : null
            );
        }
    }

    /**
     * Extract parameters from PHPUnit data provider
     * 
     * @param TestMethod $test
     * @return array<string, string> Array of parameter name => value pairs
     */
    private function extractDataProviderParams(TestMethod $test): array
    {
        try {
            $originalData = $this->getOriginalDataProviderData($test);
            if ($originalData !== null && is_array($originalData)) {
                $normalized = $this->normalizeDataProviderData($originalData);
                $secondRun = $this->getOriginalDataProviderData($test);
                $normalized = ParameterValue::stableOnly(
                    $normalized,
                    is_array($secondRun) ? $this->normalizeDataProviderData($secondRun) : [],
                );

                $hasOpaque = false;
                foreach ($normalized as $value) {
                    if ($value === ParameterValue::OPAQUE) {
                        $hasOpaque = true;
                        break;
                    }
                }

                if ($hasOpaque) {
                    $fallback = (string) ($this->getCurrentDataSetName($test) ?? '0');
                    foreach ($normalized as $key => $value) {
                        if ($value === ParameterValue::OPAQUE) {
                            $normalized[$key] = $fallback;
                        }
                    }
                }

                return $normalized;
            }
            return [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Get original data provider data by calling the data provider method directly
     * This preserves associative array structure
     * 
     * @param TestMethod $test
     * @return array|null Original data provider data or null if not available
     */
    private function getOriginalDataProviderData(TestMethod $test): ?array
    {
        try {
            $providerNames = $this->getDataProviderMethodNames($test);
            if (empty($providerNames)) {
                return null;
            }

            $dataSetName = $this->getCurrentDataSetName($test);
            if ($dataSetName === null) {
                return null;
            }

            foreach ($providerNames as $providerName) {
                $allDataSets = $this->invokeDataProviderMethod($test->className(), $providerName);
                if (!is_array($allDataSets)) {
                    continue;
                }
                $found = $this->findDataSet($allDataSets, $dataSetName);
                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Get data provider method names from test method attributes
     *
     * @return string[]
     */
    private function getDataProviderMethodNames(TestMethod $test): array
    {
        $names = [];
        $testReflection = new \ReflectionMethod($test->className(), $test->methodName());

        foreach ($testReflection->getAttributes() as $attribute) {
            $attributeName = $attribute->getName();
            if (strpos($attributeName, 'DataProvider') !== false) {
                $args = $attribute->getArguments();
                if (!empty($args) && is_string($args[0])) {
                    $names[] = $args[0];
                }
            }
        }

        return $names;
    }

    /**
     * Invoke data provider method to get all data sets
     */
    private function invokeDataProviderMethod(string $className, string $methodName): ?array
    {
        $classReflection = new \ReflectionClass($className);
        if (!$classReflection->hasMethod($methodName)) {
            return null;
        }
        
        $method = $classReflection->getMethod($methodName);
        if (!$method->isStatic() || !$method->isPublic()) {
            return null;
        }
        
        $result = $method->invoke(null);

        if ($result instanceof \Traversable) {
            $result = iterator_to_array($result, true);
        }

        return is_array($result) ? $result : null;
    }

    /**
     * Get current data set name from test data
     */
    private function getCurrentDataSetName(TestMethod $test): int|string|null
    {
        if (!method_exists($test, 'testData')) {
            return null;
        }
        
        $testDataObj = $test->testData();
        $dataProviderData = $this->getDataProviderDataFromCollection($testDataObj);
        
        if ($dataProviderData === null) {
            return null;
        }
        
        return $this->getDataSetName($dataProviderData);
    }

    /**
     * Get DataFromDataProvider object from TestDataCollection
     */
    private function getDataProviderDataFromCollection(object $testDataObj): ?object
    {
        $reflection = new \ReflectionClass($testDataObj);
        
        if (!$reflection->hasProperty('data')) {
            return null;
        }
        
        $dataProperty = $reflection->getProperty('data');
        $dataProperty->setAccessible(true);
        $dataArray = $dataProperty->getValue($testDataObj);
        
        return (is_array($dataArray) && !empty($dataArray)) ? $dataArray[0] : null;
    }

    /**
     * Get data set name from DataFromDataProvider object
     */
    private function getDataSetName(object $dataProviderData): int|string|null
    {
        $reflection = new \ReflectionClass($dataProviderData);
        
        if (!$reflection->hasMethod('dataSetName')) {
            return null;
        }
        
        $method = $reflection->getMethod('dataSetName');
        $method->setAccessible(true);
        
        return $method->invoke($dataProviderData);
    }

    /**
     * Find matching data set in all data sets by name or index
     */
    private function findDataSet(array $allDataSets, int|string $dataSetName): ?array
    {
        if (isset($allDataSets[$dataSetName])) {
            return $allDataSets[$dataSetName];
        }
        
        if (is_int($dataSetName)) {
            $allDataSetsValues = array_values($allDataSets);
            return $allDataSetsValues[$dataSetName] ?? null;
        }
        
        return null;
    }

    /**
     * Normalize data provider data into parameter format
     * Handles different data provider formats:
     * - Simple array: ['v1', 'v2'] -> ['param0' => 'v1', 'param1' => 'v2']
     * - Associative array: ['version' => 'v1'] -> ['version' => 'v1']
     * - Parameter pairs: ['version', 'v1'] -> ['version' => 'v1']
     * 
     * @param array $data Data from data provider
     * @return array<string, string> Normalized parameters
     */
    private function normalizeDataProviderData(array $data): array
    {
        $params = [];
        
        // Check if indexed array with parameter pairs [name, value, ...]
        if ($this->isIndexedArray($data) && $this->looksLikeParameterPairs($data)) {
            for ($i = 0; $i < count($data); $i += 2) {
                $params[ParameterValue::toString($data[$i])] = ParameterValue::toString($data[$i + 1]);
            }
            return $params;
        }
        
        // Handle as regular array (indexed or associative)
        foreach ($data as $key => $value) {
            $paramName = is_numeric($key) ? 'param' . $key : $key;
            $params[$paramName] = ParameterValue::toString($value);
        }
        
        return $params;
    }

    /**
     * Check if array looks like parameter pairs [name, value, name, value, ...]
     */
    private function looksLikeParameterPairs(array $data): bool
    {
        if (count($data) < 2 || count($data) % 2 !== 0) {
            return false;
        }
        
        for ($i = 0; $i < count($data); $i += 2) {
            $nameCandidate = $data[$i];
            
            // Name must be a non-empty string that looks like a parameter name
            if (!is_string($nameCandidate) 
                || empty($nameCandidate) 
                || is_numeric($nameCandidate) 
                || strlen($nameCandidate) < 3
                || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $nameCandidate)
                || $nameCandidate === ($data[$i + 1] ?? null)) {
                return false;
            }
        }
        
        return true;
    }

    /**
     * Check if array is indexed (numeric keys starting from 0)
     */
    private function isIndexedArray(array $array): bool
    {
        if (empty($array)) {
            return false;
        }

        return array_keys($array) === range(0, count($array) - 1);
    }
}
