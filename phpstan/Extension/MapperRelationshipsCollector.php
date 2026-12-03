<?php

declare(strict_types=1);

namespace CodeSleeve\Holloway\PhpStan\Extension;

use CodeSleeve\Holloway\Mapper;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassNode;

/**
 * Collects, from each mapper class, the factory it declares (its $factory default, walking up the parent classes) and
 * the relationship names its own defineRelations() declares with literal names. FactoryRelationshipRule puts these
 * together with the names that factories are given.
 *
 * Every statement of defineRelations() that calls a method is looked at: $this->hasOne/hasMany/belongsTo/
 * belongsToMany/custom/customOne/customMany('name', ...) declares a relationship, and parent::defineRelations()
 * declares the parent's. Any other call, or a relationship name that isn't a literal string, makes the set of names
 * unknown ('dynamic'), because it might declare relationships that can't be seen.
 *
 * @implements Collector<InClassNode, array{class: string, parent: string|null, factory: string|null, declares: bool, callsParent: bool, names: list<string>, dynamic: bool}>
 */
final class MapperRelationshipsCollector implements Collector
{
    private const RELATIONSHIP_METHODS = ['hasOne', 'hasMany', 'belongsTo', 'belongsToMany', 'custom', 'customOne', 'customMany'];

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        $class = $node->getClassReflection();

        if (!$class->isSubclassOf(Mapper::class)) {
            return null;
        }

        $data = [
            'class'       => $class->getName(),
            'parent'      => $class->getParentClass()?->getName(),
            'factory'     => $this->factoryOf($node),
            'declares'    => false,
            'callsParent' => false,
            'names'       => [],
            'dynamic'     => false,
        ];

        $method = $node->getOriginalNode()->getMethod('defineRelations');

        if ($method === null) {
            return $data;
        }

        $data['declares'] = true;

        /** @var list<Expression> $statements */
        $statements = (new NodeFinder())->findInstanceOf($method->stmts ?? [], Expression::class);

        foreach ($statements as $statement) {
            $call = $statement->expr;

            if ($call instanceof StaticCall && $call->class instanceof Name && $call->class->toLowerString() === 'parent'
                && $call->name instanceof Identifier && $call->name->toLowerString() === 'definerelations') {
                $data['callsParent'] = true;
                continue;
            }

            if ($call instanceof StaticCall) {
                $data['dynamic'] = true;
                continue;
            }

            if (!$call instanceof MethodCall) {
                continue;
            }

            $isRelationship = $call->var instanceof Variable && $call->var->name === 'this'
                && $call->name instanceof Identifier && in_array($call->name->toString(), self::RELATIONSHIP_METHODS, true);
            $name = $call->getArgs()[0]->value ?? null;

            if ($isRelationship && $name instanceof String_) {
                $data['names'][] = $name->value;
            } else {
                $data['dynamic'] = true;
            }
        }

        return $data;
    }

    /**
     * The default value of the mapper's $factory property, from the class or the nearest parent that sets one.
     */
    private function factoryOf(InClassNode $node): ?string
    {
        $class = $node->getClassReflection();

        do {
            $defaults = $class->getNativeReflection()->getDefaultProperties();

            if (isset($defaults['factory']) && is_string($defaults['factory']) && $defaults['factory'] !== '') {
                return ltrim($defaults['factory'], '\\');
            }

            $class = $class->getParentClass();
        } while ($class !== null);

        return null;
    }
}
