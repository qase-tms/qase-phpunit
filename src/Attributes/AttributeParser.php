<?php

namespace Qase\PHPUnitReporter\Attributes;


use PHPUnit\Metadata\Api\Groups;
use Qase\PhpCommons\Interfaces\LoggerInterface;
use Qase\PHPUnitReporter\Models\Metadata;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;

class AttributeParser implements AttributeParserInterface
{
    private AttributeReaderInterface $reader;
    private LoggerInterface $logger;
    private bool $tagsFromGroups;

    public function __construct(LoggerInterface $logger, AttributeReaderInterface $reader, bool $tagsFromGroups = false)
    {
        $this->reader = $reader;
        $this->logger = $logger;
        $this->tagsFromGroups = $tagsFromGroups;
    }

    public function parseAttribute(string $className, string $methodName): Metadata
    {
        try {
            $classRef = $this->getReflectionClass($className);
            $methodRef = $this->getReflectionMethod($className, $methodName);

            $annotations = [
                ...$this->reader->getClassAnnotations($classRef),
                ...$this->reader->getMethodAnnotations($methodRef)
            ];

            $metadata = $this->getMetadataFromAnnotations($annotations);

            if ($this->tagsFromGroups) {
                $metadata->tags = array_values(array_unique([...$metadata->tags, ...$this->groupsOf($className, $methodName)]));
            }

            return $metadata;
        } catch (ReflectionException $e) {
            $this->logger->error("Annotations not loaded: {$e->getMessage()}");
            return new Metadata();
        }
    }

    /**
     * @return string[]
     */
    private function groupsOf(string $className, string $methodName): array
    {
        // Without virtual groups PHPUnit still answers `default` for a test that has none
        return array_values(array_filter(
            (new Groups())->groups($className, $methodName, false),
            static fn(string $group): bool => $group !== 'default' && !str_starts_with($group, '__phpunit_'),
        ));
    }

    /**
     * @throws ReflectionException
     */
    private function getReflectionClass(string $className): ReflectionClass
    {
        return new ReflectionClass($className);
    }

    /**
     * @throws ReflectionException
     */
    private function getReflectionMethod(string $className, string $methodName): ReflectionMethod
    {
        return new ReflectionMethod($className, $methodName);
    }

    private function getMetadataFromAnnotations(array $annotations): Metadata
    {
        $metadata = new Metadata();

        foreach ($annotations as $annotation) {
            if ($annotation instanceof TitleAttributeInterface) {
                $metadata->title = $annotation->getValue();
            }

            if ($annotation instanceof QaseIdAttributeInterface) {
                $metadata->qaseIds[] = $annotation->getValue();
            }

            if ($annotation instanceof QaseIdsAttributeInterface) {
                $metadata->qaseIds = array_merge($metadata->qaseIds, $annotation->getValue());
            }

            if ($annotation instanceof SuiteAttributeInterface) {
                $metadata->suites[] = $annotation->getValue();
            }

            if ($annotation instanceof FieldAttributeInterface) {
                $metadata->fields[$annotation->getName()] = $annotation->getValue();
            }

            if ($annotation instanceof ParameterAttributeInterface) {
                $metadata->parameters[$annotation->getName()] = $annotation->getValue();
            }

            if ($annotation instanceof TagsAttributeInterface) {
                $metadata->tags = array_merge($metadata->tags, $annotation->getTags());
            }
        }

        return $metadata;
    }
}
