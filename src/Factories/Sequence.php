<?php

namespace CodeSleeve\Holloway\Factories;

use Closure;
use InvalidArgumentException;

/**
 * A state that changes with each entity a factory builds. EntityFactory::sequence() creates these.
 *
 * @internal
 */
final class Sequence
{
    /**
     * @var list<array<string, mixed>|Closure>
     */
    private array $states;

    /**
     * @param array<string, mixed>|Closure ...$states
     */
    public function __construct(array|Closure ...$states)
    {
        if ($states === []) {
            throw new InvalidArgumentException('A sequence needs at least one state.');
        }

        $this->states = array_values($states);
    }

    /**
     * Return the attributes of the state for the entity at the given index of the build. The states take turns;
     * a Closure is called with the index and the attributes resolved so far.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function attributesFor(int $index, array $attributes) : array
    {
        $state = $this->states[$index % count($this->states)];

        return $state instanceof Closure ? $state($index, $attributes) : $state;
    }
}
