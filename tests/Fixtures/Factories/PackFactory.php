<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Factories;

use CodeSleeve\Holloway\Factories\EntityFactory;
use CodeSleeve\Holloway\Tests\Fixtures\Entities\Pack;

/**
 * @extends EntityFactory<Pack>
 */
class PackFactory extends EntityFactory
{
    protected string $entity = Pack::class;

    public function definition() : array
    {
        return [
            'name' => 'Factory Pack ' . $this->faker()->unique()->numberBetween(1, 1000000),
        ];
    }
}
