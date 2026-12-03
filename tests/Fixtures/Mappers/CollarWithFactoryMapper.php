<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

use CodeSleeve\Holloway\Tests\Fixtures\Factories\CollarFactory;

/**
 * A collar mapper that declares its class-based factory.
 */
class CollarWithFactoryMapper extends CollarMapper
{
    protected ?string $factory = CollarFactory::class;
}
