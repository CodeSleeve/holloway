<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

use CodeSleeve\Holloway\Tests\Fixtures\Factories\CompanyFactory;

/**
 * A company mapper that declares its class-based factory.
 */
class CompanyWithFactoryMapper extends CompanyMapper
{
    protected ?string $factory = CompanyFactory::class;
}
