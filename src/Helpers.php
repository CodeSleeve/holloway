<?php

namespace CodeSleeve\Holloway;

use Illuminate\Container\Container;
use CodeSleeve\Holloway\Factories\EntityFactory;

/**
 * Return a factory for the given entity class: factory(Class), factory(Class, amount), factory(Class, name) or
 * factory(Class, name, amount).
 *
 * When the entity's mapper declares a class-based factory (its $factory property), a new instance of that factory is
 * returned (with count() set to the amount, if one is given). Otherwise a legacy builder is returned for the definition
 * registered with the CodeSleeve\Holloway\Factory that is bound in the container.
 *
 * @param  class-string  $class
 * @param  mixed         ...$arguments
 * @return EntityFactory<object>|FactoryBuilder
 */
function factory(string $class, ...$arguments)
{
    $named = isset($arguments[0]) && is_string($arguments[0]);
    $amount = $named ? ($arguments[1] ?? 1) : ($arguments[0] ?? null);

    $holloway = Holloway::instance();
    $factoryClass = $holloway->hasMapperFor($class) ? $holloway->getMapper($class)->getFactory() : null;

    if ($factoryClass !== null) {
        return $factoryClass::new()->times($amount);
    }

    $builder = Container::getInstance()->make(Factory::class)->of($class);

    return $amount === null ? $builder : $builder->times($amount);
}
