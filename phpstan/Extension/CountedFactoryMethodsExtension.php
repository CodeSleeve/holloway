<?php

declare(strict_types=1);

namespace CodeSleeve\Holloway\PhpStan\Extension;

use CodeSleeve\Holloway\Factories\CountedFactory;
use CodeSleeve\Holloway\Factories\EntityFactory;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\MethodsClassReflectionExtension;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\ObjectType;

/**
 * Teaches PHPStan about the state methods that a CountedFactory forwards to its factory through __call():
 * PupFactory::new()->count(3)->white() calls PupFactory::white() and returns CountedFactory<Pup, PupFactory>,
 * so the result stays plural.
 *
 * The factory comes from the second template type of CountedFactory<TEntity, TFactory>, which
 * EntityFactory::count() sets. A forwarded method is a public instance method that the factory class declares
 * (not one of EntityFactory's own) and that returns a factory.
 */
final class CountedFactoryMethodsExtension implements MethodsClassReflectionExtension
{
    public function __construct(
        private readonly ReflectionProvider $reflectionProvider,
    ) {}

    public function hasMethod(ClassReflection $classReflection, string $methodName): bool
    {
        return $this->resolve($classReflection, $methodName) !== null;
    }

    public function getMethod(ClassReflection $classReflection, string $methodName): MethodReflection
    {
        $method = $this->resolve($classReflection, $methodName);

        if ($method === null) {
            throw new \LogicException("Method {$methodName}() is not a state method of the counted factory.");
        }

        return $method;
    }

    private function resolve(ClassReflection $classReflection, string $methodName): ?ScopeMethodReflection
    {
        if ($classReflection->getName() !== CountedFactory::class) {
            return null;
        }

        $templates = $classReflection->getActiveTemplateTypeMap();
        $entityType = $templates->getType('TEntity');
        $factoryType = $templates->getType('TFactory');

        if ($entityType === null || $factoryType === null) {
            return null;
        }

        $factoryClassNames = $factoryType->getObjectClassNames();

        if (count($factoryClassNames) !== 1 || !$this->reflectionProvider->hasClass($factoryClassNames[0])) {
            return null;
        }

        $factory = $this->reflectionProvider->getClass($factoryClassNames[0]);

        if (!$factory->hasNativeMethod($methodName)) {
            return null;
        }

        $method = $factory->getNativeMethod($methodName);

        if (!$method->isPublic() || $method->isStatic() || $method->getDeclaringClass()->getName() === EntityFactory::class) {
            return null;
        }

        $returnsFactory = (new ObjectType(EntityFactory::class))->isSuperTypeOf($method->getOnlyVariant()->getReturnType());

        if (!$returnsFactory->yes()) {
            return null;
        }

        $returnType = new GenericObjectType(CountedFactory::class, [$entityType, $factoryType]);

        return new ScopeMethodReflection($classReflection, $methodName, $method, $returnType, 0);
    }
}
