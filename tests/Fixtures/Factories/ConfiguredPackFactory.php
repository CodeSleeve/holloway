<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Factories;

/**
 * A pack factory with an aggregate rule: every pack gets a white pup by default.
 */
class ConfiguredPackFactory extends PackFactory
{
    public static int $configureCalls = 0;

    protected function configure() : static
    {
        static::$configureCalls++;

        return $this->has('pups', 1, ['coat' => 'white']);
    }
}
