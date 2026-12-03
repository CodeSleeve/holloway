<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

use CodeSleeve\Holloway\Tests\Fixtures\Factories\PackFactory;

/**
 * A pack mapper that declares its class-based factory.
 */
class PackWithFactoryMapper extends PackMapper
{
    protected ?string $factory = PackFactory::class;
}
