<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Factories;

use CodeSleeve\Holloway\Factories\EntityFactory;
use CodeSleeve\Holloway\Tests\Fixtures\Entities\PupFood;

/**
 * Uses the foreign key column ('company_id') for its parent, so it only gets the company's key.
 *
 * @extends EntityFactory<PupFood>
 */
class PupFoodFactory extends EntityFactory
{
    protected string $entity = PupFood::class;

    public function definition() : array
    {
        return [
            'company_id' => CompanyFactory::new(),
            'name'       => $this->faker()->word(),
        ];
    }
}
