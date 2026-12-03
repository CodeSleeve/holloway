<?php

namespace CodeSleeve\Holloway\Factories;

use Closure;
use ReflectionMethod;
use BadMethodCallException;
use Illuminate\Support\Collection;
use CodeSleeve\Holloway\FactoryBuilder;

/**
 * A factory with a count, which EntityFactory::count() returns. Its make() and create() always return a Collection,
 * where an EntityFactory's always return a single entity, so each of them has one honest return type.
 *
 * It takes every modifier that an EntityFactory takes, and each one returns a CountedFactory with the same count.
 * That includes the state methods of the factory (PupFactory::new()->count(3)->white()), which it forwards.
 *
 * @template-covariant TEntity = mixed
 * @template-covariant TFactory of EntityFactory<TEntity> = EntityFactory<TEntity>
 */
final class CountedFactory
{
    /**
     * @param  TFactory  $factory
     */
    public function __construct(private EntityFactory $factory, private int $count)
    {
        //
    }

    /**
     * Return the factory that builds each entity.
     *
     * @return TFactory
     */
    public function getFactory() : EntityFactory
    {
        return $this->factory;
    }

    /**
     * Return the number of entities to build.
     */
    public function getCount() : int
    {
        return $this->count;
    }

    /**
     * @return class-string<TEntity>
     */
    public function getEntityClassName() : string
    {
        return $this->factory->getEntityClassName();
    }

    // =======================================================================//
    // Modifiers (each returns a changed copy with the same count)
    // =======================================================================//

    /**
     * Build the given number of entities instead.
     */
    public function count(int $count) : static
    {
        return new static($this->factory, $count);
    }

    /**
     * @see EntityFactory::state()
     *
     * @param  array<string, mixed>|Closure|string  $state
     */
    public function state(array|Closure|string $state) : static
    {
        return $this->with($this->factory->state($state));
    }

    /**
     * @see EntityFactory::states()
     *
     * @param  string|array<int, string>  ...$states
     */
    public function states(string|array ...$states) : static
    {
        return $this->with($this->factory->states(...$states));
    }

    /**
     * @see EntityFactory::sequence()
     *
     * @param  array<string, mixed>|Closure  ...$states
     */
    public function sequence(array|Closure ...$states) : static
    {
        return $this->with($this->factory->sequence(...$states));
    }

    /**
     * @see EntityFactory::for()
     *
     * @param  string|array<string, mixed>|Closure|null  $relationshipOrState
     */
    public function for(object|string $parent, string|array|Closure|null $relationshipOrState = null) : static
    {
        return $this->with($this->factory->for($parent, $relationshipOrState));
    }

    /**
     * @see EntityFactory::has()
     *
     * @param  EntityFactory<*>|CountedFactory<*, *>|FactoryBuilder|string  $factory
     * @param  array<string, mixed>|Closure                                       $state
     */
    public function has(EntityFactory|CountedFactory|FactoryBuilder|string $factory, string|int|null $relationshipOrCount = null, array|Closure $state = []) : static
    {
        return $this->with($this->factory->has($factory, $relationshipOrCount, $state));
    }

    /**
     * @see EntityFactory::hasAttached()
     *
     * @param  EntityFactory<*>|CountedFactory<*, *>|FactoryBuilder|string  $factory
     * @param  array<string, mixed>|int|null                                      $pivotOrCount
     * @param  string|array<string, mixed>|null                                   $relationshipOrPivot
     * @param  array<string, mixed>|Closure                                       $state
     */
    public function hasAttached(
        EntityFactory|CountedFactory|FactoryBuilder|string $factory,
        array|int|null $pivotOrCount = null,
        string|array|null $relationshipOrPivot = null,
        array|Closure $state = []
    ) : static {
        return $this->with($this->factory->hasAttached($factory, $pivotOrCount, $relationshipOrPivot, $state));
    }

    /**
     * @see EntityFactory::recycle()
     *
     * @param  object|iterable<object>  $entities
     */
    public function recycle(object|iterable $entities) : static
    {
        return $this->with($this->factory->recycle($entities));
    }

    /**
     * @see EntityFactory::afterMaking()
     */
    public function afterMaking(Closure $callback) : static
    {
        return $this->with($this->factory->afterMaking($callback));
    }

    /**
     * @see EntityFactory::afterCreating()
     */
    public function afterCreating(Closure $callback) : static
    {
        return $this->with($this->factory->afterCreating($callback));
    }

    /**
     * Call a state method of the factory (PupFactory::new()->count(3)->white()) and keep the count.
     *
     * @param  array<int, mixed>  $arguments
     */
    public function __call(string $method, array $arguments) : static
    {
        if (!$this->isStateMethod($method)) {
            throw new BadMethodCallException(
                'Call to undefined method ' . static::class . "::$method(); [$method] is not a public method of " . get_class($this->factory) . '.'
            );
        }

        $factory = $this->factory->$method(...$arguments);

        if (!$factory instanceof EntityFactory) {
            throw new BadMethodCallException(
                get_class($this->factory) . "::$method() doesn't return a factory, so it can't be called on a " . static::class . '.'
            );
        }

        /** @var TFactory $factory */
        return $this->with($factory);
    }

    // =======================================================================//
    // Building
    // =======================================================================//

    /**
     * Return the resolved attributes of each entity. Nested factories and for() factories are created (stored),
     * because their keys are needed.
     *
     * @param  array<string, mixed>  $overrides
     * @return list<array<string, mixed>>
     */
    public function raw(array $overrides = []) : array
    {
        return $this->factory->rawAttributes($this->count, $overrides);
    }

    /**
     * Make the entities without touching the database (see EntityFactory::make()).
     *
     * @param  array<string, mixed>  $overrides
     * @return Collection<int, TEntity>
     */
    public function make(array $overrides = []) : Collection
    {
        return $this->factory->buildEntities($this->count, $overrides, false);
    }

    /**
     * Make the entities and store them (see EntityFactory::create()).
     *
     * @param  array<string, mixed>  $overrides
     * @return Collection<int, TEntity>
     */
    public function create(array $overrides = []) : Collection
    {
        return $this->factory->buildEntities($this->count, $overrides, true);
    }

    /**
     * @param  TFactory  $factory
     */
    private function with(EntityFactory $factory) : static
    {
        return new static($factory, $this->count);
    }

    /**
     * Whether the method is a public instance method that a factory class declares (not one of EntityFactory's own).
     */
    private function isStateMethod(string $method) : bool
    {
        if (!method_exists($this->factory, $method)) {
            return false;
        }

        $reflection = new ReflectionMethod($this->factory, $method);

        return $reflection->isPublic() && !$reflection->isStatic()
            && is_subclass_of($reflection->getDeclaringClass()->getName(), EntityFactory::class);
    }
}
