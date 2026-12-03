<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

use CodeSleeve\Holloway\Tests\Fixtures\Factories\ConfiguredPupFactory;

/**
 * A pup mapper that declares a factory with a configure().
 */
class PupWithConfiguredFactoryMapper extends PupMapper
{
    protected ?string $factory = ConfiguredPupFactory::class;
}
