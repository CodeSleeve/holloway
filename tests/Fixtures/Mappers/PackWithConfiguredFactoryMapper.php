<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

use CodeSleeve\Holloway\Tests\Fixtures\Factories\ConfiguredPackFactory;

/**
 * A pack mapper that declares a factory with a configure().
 */
class PackWithConfiguredFactoryMapper extends PackMapper
{
    protected ?string $factory = ConfiguredPackFactory::class;
}
