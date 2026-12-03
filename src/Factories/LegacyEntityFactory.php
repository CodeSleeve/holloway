<?php

namespace CodeSleeve\Holloway\Factories;

use Closure;
use Illuminate\Support\Collection;

/**
 * Runs a legacy FactoryBuilder on the EntityFactory engine. FactoryBuilder::toEntityFactory() makes these.
 *
 * The attributes come from the legacy pipeline exactly as before (the definition closure and the named states, both
 * called with the caller's attributes, then the caller's attributes, then the legacy expansion of Closures and
 * builders). Anything added on the engine side (for() parents, plain states) is applied on top of them. Entities
 * are filled in one factoryFill() call (relationships included), and the entities of a create() are passed to the
 * mapper's factoryInsert() in one call, as the legacy builder always did.
 *
 * @internal
 *
 * @extends EntityFactory<object>
 */
final class LegacyEntityFactory extends EntityFactory
{
    /**
     * @var Closure(array<string, mixed>): array<string, mixed>
     */
    private Closure $legacyAttributes;

    /**
     * @param  class-string                                         $entity
     * @param  Closure(array<string, mixed>): array<string, mixed>  $attributes     Resolves the legacy attributes
     * @param  Closure(object): void                                $afterMaking    Calls the legacy afterMaking callbacks
     * @param  Closure(object): void                                $afterCreating  Calls the legacy afterCreating callbacks
     */
    public static function fromLegacy(string $entity, Closure $attributes, Closure $afterMaking, Closure $afterCreating, ?int $count) : self
    {
        $factory = new self();
        $factory->entity = $entity;
        $factory->legacyAttributes = $attributes;
        $factory->afterMaking = [$afterMaking];
        $factory->afterCreating = [$afterCreating];
        $factory->count = $count;

        return $factory;
    }

    public function definition() : array
    {
        return ($this->legacyAttributes)([]);
    }

    protected function attributesFor(array $overrides, int $index, array $parents, bool $persist) : array
    {
        $attributes = ($this->legacyAttributes)($overrides);

        foreach ($this->states as $state) {
            $attributes = array_merge($attributes, $this->stateAttributes($state, $index, $attributes));
        }

        [$attributes] = $this->applyParents($attributes, $parents);

        return $attributes;
    }

    /**
     * Legacy entities are filled in one factoryFill() call, relationships included, as they always were.
     */
    protected function fill(mixed $entity, array $attributes) : void
    {
        $this->mapper()->factoryFill($entity, $attributes);
    }

    protected function persist(Collection $entities) : void
    {
        $this->mapper()->factoryInsert($this->count === null ? $entities->first() : $entities);
    }
}
