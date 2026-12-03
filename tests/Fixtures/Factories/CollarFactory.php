<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Factories;

use CodeSleeve\Holloway\Factories\EntityFactory;
use CodeSleeve\Holloway\Tests\Fixtures\Entities\Collar;

/**
 * Its pup comes from a factory that makes its own pack, so one collar makes a whole chain of parents.
 *
 * @extends EntityFactory<Collar>
 */
class CollarFactory extends EntityFactory
{
    protected string $entity = Collar::class;

    public function definition() : array
    {
        return [
            'pup'     => PupFactory::new(),
            'company' => CompanyFactory::new(),
            'color'   => 'red',
        ];
    }
}
