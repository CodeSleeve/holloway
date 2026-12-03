<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

use CodeSleeve\Holloway\Tests\Fixtures\Factories\PupFactory;

/**
 * A pup mapper that declares its class-based factory.
 */
class PupWithFactoryMapper extends PupMapper
{
    protected ?string $factory = PupFactory::class;
}
