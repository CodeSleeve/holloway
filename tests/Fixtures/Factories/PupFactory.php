<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Factories;

use CodeSleeve\Holloway\Factories\EntityFactory;
use CodeSleeve\Holloway\Tests\Fixtures\Entities\Pup;

/**
 * Uses the name of the belongs-to relationship ('pack') for its parent, so the pup gets both the pack and its key.
 *
 * @extends EntityFactory<Pup>
 */
class PupFactory extends EntityFactory
{
    protected string $entity = Pup::class;

    public function definition() : array
    {
        return [
            'pack'       => PackFactory::new(),
            'first_name' => $this->faker()->firstName(),
            'last_name'  => 'Factory',
            'coat'       => 'brindle',
        ];
    }

    public function white() : static
    {
        return $this->state(['coat' => 'white']);
    }
}
