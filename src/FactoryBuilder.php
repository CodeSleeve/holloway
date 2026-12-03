<?php

namespace CodeSleeve\Holloway;

use Illuminate\Support\Collection;
use CodeSleeve\Holloway\Factories\{CountedFactory, EntityFactory, LegacyEntityFactory};
use Faker\Generator as Faker;
use Illuminate\Database\Eloquent\FactoryBuilder as EloquentFactoryBuilder;
use InvalidArgumentException;

class FactoryBuilder extends EloquentFactoryBuilder
{
    /**
     * @var Mapper
     */
    protected $mapper;

    /**
     * Create an new builder instance.
     *
     * @param Mapper $mapper
     * @param string $class
     * @param array  $definitions
     * @param array  $states
     * @param array  $afterMaking
     * @param array  $afterCreating
     * @param Faker  $faker
     */
    public function __construct(
        Mapper $mapper,
        $class,
        array $definitions,
        array $states,
        array $afterMaking,
        array $afterCreating,
        Faker $faker
    ) {
        $this->mapper = $mapper;

        parent::__construct($class, $definitions, $states, $afterMaking, $afterCreating, $faker);
    }

    /**
     * Create a collection of models and persist them to the database.
     *
     * @param  array  $attributes
     * @return mixed
     */
    public function create(array $attributes = [])
    {
        return $this->toEntityFactory()->create($attributes);
    }

    /**
     * Create a collection of entities, one per set of attributes, and persist them to the database.
     *
     * @param  iterable  $records
     * @return Collection
     */
    public function createMany(iterable $records)
    {
        $results = [];

        foreach ($records as $attributes) {
            $results[] = $this->create($attributes);
        }

        return new Collection($results);
    }

    /**
     * Create a collection of models.
     *
     * @param  array  $attributes
     * @return mixed
     */
    public function make(array $attributes = [])
    {
        return $this->toEntityFactory()->make($attributes);
    }

    /**
     * Get the raw attribute array for a given entity (or a list of them when an amount is set).
     *
     * @param  array  $attributes
     * @return array
     */
    public function raw(array $attributes = [])
    {
        return $this->toEntityFactory()->raw($attributes);
    }

    /**
     * Return a class-based factory that builds what this builder builds now: its definition, active states, amount and
     * callbacks (a CountedFactory when an amount is set). Later changes to this builder don't change the factory. This
     * is how the legacy API runs on the EntityFactory engine, and how a legacy builder can be given to for(), has()
     * and hasAttached().
     *
     * @return EntityFactory<*>|CountedFactory<*, *>
     *
     * @throws InvalidArgumentException
     */
    public function toEntityFactory() : EntityFactory|CountedFactory
    {
        if (!isset($this->definitions[$this->class])) {
            throw new InvalidArgumentException("Unable to locate factory for [{$this->class}].");
        }

        $builder = clone $this;

        $factory = LegacyEntityFactory::fromLegacy(
            $this->class,
            fn(array $attributes) => $builder->getRawAttributes($attributes),
            fn($entity) => $builder->callAfterMaking(new Collection([$entity])),
            fn($entity) => $builder->callAfterCreating(new Collection([$entity]))
        );

        return $this->amount === null ? $factory : $factory->count($this->amount);
    }

    /**
     * Expand all attributes to their underlying values.
     *
     * @param  array  $attributes
     * @return array
     */
    protected function expandAttributes(array $attributes)
    {
        foreach ($attributes as &$attribute) {
            if (is_callable($attribute) && ! is_string($attribute)) {
                $attribute = $attribute($attributes);
            }

            if ($attribute instanceof static) {
                $attribute = $attribute->mapper->getIdentifier($attribute->create());
            } elseif ($attribute instanceof EntityFactory) {
                $entity = $attribute->create();
                $attribute = Holloway::instance()->getMapper($entity)->getIdentifier($entity);
            }
        }

        return $attributes;
    }
}
