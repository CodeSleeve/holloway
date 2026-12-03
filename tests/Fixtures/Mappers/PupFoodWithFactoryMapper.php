<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

use CodeSleeve\Holloway\Tests\Fixtures\Factories\PupFoodFactory;

/**
 * A pup food mapper that declares its class-based factory.
 */
class PupFoodWithFactoryMapper extends PupFoodMapper
{
    protected ?string $factory = PupFoodFactory::class;
}
