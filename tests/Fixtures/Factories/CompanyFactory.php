<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Factories;

use CodeSleeve\Holloway\Factories\EntityFactory;
use CodeSleeve\Holloway\Tests\Fixtures\Entities\Company;

/**
 * @extends EntityFactory<Company>
 */
class CompanyFactory extends EntityFactory
{
    protected string $entity = Company::class;

    public function definition() : array
    {
        return [
            'name'       => $this->faker()->company(),
            'founded_at' => '2001-02-03',
        ];
    }
}
