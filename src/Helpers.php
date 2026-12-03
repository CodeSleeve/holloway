<?php

namespace CodeSleeve\Holloway;

use Illuminate\Container\Container;
use CodeSleeve\Holloway\Factories\{CountedFactory, EntityFactory};

/**
 * Return a factory for the given entity class: factory(Class), factory(Class, amount), factory(Class, name) or
 * factory(Class, name, amount).
 *
 * When the entity's mapper declares a class-based factory (its $factory property), a new instance of that factory is
 * returned (or, when an amount is given, its count() with the amount, whose make() and create() return a Collection). Otherwise a legacy builder is returned for the definition
 * registered with the CodeSleeve\Holloway\Factory that is bound in the container.
 *
 * @param  class-string  $class
 * @param  mixed         ...$arguments
 * @return EntityFactory<*>|CountedFactory<*, *>|FactoryBuilder
 */
function factory(string $class, ...$arguments)
{
    $named = isset($arguments[0]) && is_string($arguments[0]);
    $amount = $named ? ($arguments[1] ?? 1) : ($arguments[0] ?? null);

    $holloway = Holloway::instance();
    $factoryClass = $holloway->hasMapperFor($class) ? $holloway->getMapper($class)->getFactory() : null;

    if ($factoryClass !== null) {
        return $amount === null ? $factoryClass::new() : $factoryClass::new()->count($amount);
    }

    $builder = Container::getInstance()->make(Factory::class)->of($class);

    return $amount === null ? $builder : $builder->times($amount);
}
