<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Factories;

use CodeSleeve\Holloway\Factories\EntityFactory;
use CodeSleeve\Holloway\Tests\Fixtures\Entities\Pup;

/**
 * A factory that no mapper names (for the PHPStan rule tests): its relationship names can't be checked.
 *
 * @extends EntityFactory<Pup>
 */
class StrayPupFactory extends EntityFactory
{
    protected string $entity = Pup::class;

    public function definition() : array
    {
        return [];
    }
}
