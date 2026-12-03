<?php

declare(strict_types=1);

namespace CodeSleeve\Holloway\PhpStan\Extension;

use CodeSleeve\Holloway\Factories\CountedFactory;
use CodeSleeve\Holloway\Factories\EntityFactory;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Type\ObjectType;

/**
 * Collects the relationship names given to has('name'), for('name') and hasAttached('name') on an EntityFactory or a
 * CountedFactory, with the factory class. Only a first argument that is a single constant string is collected: the
 * object and factory forms, and names that aren't known statically, are left out.
 *
 * @implements Collector<MethodCall, array{factory: string, method: string, name: string, line: int}>
 */
final class FactoryRelationshipCallsCollector implements Collector
{
    private const METHODS = ['has', 'for', 'hasAttached'];

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        if (!$node->name instanceof Identifier || !in_array($node->name->toString(), self::METHODS, true)) {
            return null;
        }

        $argument = $node->getArgs()[0] ?? null;

        if ($argument === null) {
            return null;
        }

        $names = $scope->getType($argument->value)->getConstantStrings();

        if (count($names) !== 1) {
            return null;
        }

        $factory = $this->factoryClass($scope->getType($node->var));

        if ($factory === null) {
            return null;
        }

        return [
            'factory' => $factory,
            'method'  => $node->name->toString(),
            'name'    => $names[0]->getValue(),
            'line'    => $node->getStartLine(),
        ];
    }

    /**
     * The factory class of an EntityFactory receiver, or of the factory a CountedFactory receiver counts.
     */
    private function factoryClass(\PHPStan\Type\Type $receiver): ?string
    {
        if ((new ObjectType(CountedFactory::class))->isSuperTypeOf($receiver)->yes()) {
            $receiver = $receiver->getTemplateType(CountedFactory::class, 'TFactory');
        }

        if (!(new ObjectType(EntityFactory::class))->isSuperTypeOf($receiver)->yes()) {
            return null;
        }

        $classNames = $receiver->getObjectClassNames();

        return count($classNames) === 1 ? $classNames[0] : null;
    }
}
