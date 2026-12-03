<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Factories;

use CodeSleeve\Holloway\Factories\EntityFactory;
use CodeSleeve\Holloway\Tests\Fixtures\Entities\Collar;

/**
 * The factory of DynamicCollarMapper (for the PHPStan rule tests).
 *
 * @extends EntityFactory<Collar>
 */
class DynamicCollarFactory extends EntityFactory
{
    protected string $entity = Collar::class;

    public function definition() : array
    {
        return [];
    }
}
