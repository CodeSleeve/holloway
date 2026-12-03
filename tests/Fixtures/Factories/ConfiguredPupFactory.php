<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Factories;

use CodeSleeve\Holloway\Tests\Fixtures\Entities\Pup;

/**
 * A pup factory whose configure() gives every pup a default pack, a green collar and a last name set by a callback.
 */
class ConfiguredPupFactory extends PupFactory
{
    protected function configure() : static
    {
        return $this
            ->for('pack', ['name' => 'Default Pack'])
            ->has('collar', null, ['color' => 'green'])
            ->afterMaking(fn(Pup $pup) => $pup->setLastName('Configured'));
    }
}
