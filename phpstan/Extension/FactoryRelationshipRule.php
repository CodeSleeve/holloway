<?php

declare(strict_types=1);

namespace CodeSleeve\Holloway\PhpStan\Extension;

use CodeSleeve\Holloway\Mapper;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports a relationship name given to has('name'), for('name') or hasAttached('name') that the factory's mapper
 * doesn't declare: PupFactory::has('pupz'): PupMapper has no relationship named 'pupz'.
 *
 * The factory's mapper is the mapper whose $factory property names the factory class (when several do, a name
 * declared by any of them is accepted). A mapper's relationships are the literal names in its defineRelations(), or
 * in the defineRelations() it inherits, plus its parent's when it calls parent::defineRelations().
 *
 * Nothing is reported for a factory that no analysed mapper names, or when the relationships of one of its mappers
 * can't all be seen (a non-literal name, another call in defineRelations(), or a parent mapper that isn't analysed).
 *
 * @implements Rule<CollectedDataNode>
 */
final class FactoryRelationshipRule implements Rule
{
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->isOnlyFilesAnalysis()) {
            return [];
        }

        $mappers = [];

        foreach ($node->get(MapperRelationshipsCollector::class) as $collected) {
            foreach ($collected as $mapper) {
                $mappers[$mapper['class']] = $mapper;
            }
        }

        // factory class => [mapper class => relationship names, or null when they can't all be seen]
        $factories = [];

        foreach ($mappers as $class => $mapper) {
            if ($mapper['factory'] !== null) {
                $factories[$mapper['factory']][$class] = $this->relationshipsOf($class, $mappers);
            }
        }

        $errors = [];

        foreach ($node->get(FactoryRelationshipCallsCollector::class) as $file => $calls) {
            foreach ($calls as $call) {
                $factoryMappers = $factories[$call['factory']] ?? [];

                if ($factoryMappers === [] || in_array(null, $factoryMappers, true)) {
                    continue;
                }

                if (in_array($call['name'], array_merge(...array_values($factoryMappers)), true)) {
                    continue;
                }

                $mapperNames = array_map(fn(string $class) => $this->shortName($class), array_keys($factoryMappers));
                $subject = count($mapperNames) === 1 ? "{$mapperNames[0]} has no" : 'none of ' . implode(', ', $mapperNames) . ' has a';

                $errors[] = RuleErrorBuilder::message(sprintf(
                    "%s::%s('%s'): %s relationship named '%s'.",
                    $this->shortName($call['factory']),
                    $call['method'],
                    $call['name'],
                    $subject,
                    $call['name']
                ))
                    ->file($file)
                    ->line($call['line'])
                    ->identifier('holloway.factoryRelationship')
                    ->build();
            }
        }

        return $errors;
    }

    /**
     * The relationship names the mapper declares, or null when they can't all be seen.
     *
     * @param  array<string, array{class: string, parent: string|null, factory: string|null, declares: bool, callsParent: bool, names: list<string>, dynamic: bool}>  $mappers
     * @return list<string>|null
     */
    private function relationshipsOf(?string $class, array $mappers): ?array
    {
        // Holloway's own Mapper declares no relationships.
        if ($class === null || $class === Mapper::class) {
            return [];
        }

        $mapper = $mappers[$class] ?? null;

        if ($mapper === null || $mapper['dynamic']) {
            return null;
        }

        if (!$mapper['declares']) {
            return $this->relationshipsOf($mapper['parent'], $mappers);
        }

        if (!$mapper['callsParent']) {
            return $mapper['names'];
        }

        $parent = $this->relationshipsOf($mapper['parent'], $mappers);

        return $parent === null ? null : [...$parent, ...$mapper['names']];
    }

    private function shortName(string $class): string
    {
        $position = strrpos($class, '\\');

        return $position === false ? $class : substr($class, $position + 1);
    }
}
