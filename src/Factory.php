<?php

namespace CodeSleeve\Holloway;

use Faker\Generator as Faker;
use InvalidArgumentException;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Factory as EloquentFactory;

class Factory extends EloquentFactory
{
    /**
     * @var Holloway
     */
    protected $manager;

    /**
     * Create a new factory instance.
     *
     * @param  Faker     $faker
     * @param  Holloway  $manager
     *
     * @return void
     */
    public function __construct(Faker $faker, Holloway $manager)
    {
        $this->manager = $manager;

        return parent::__construct($faker);
    }

    /**
     * Create a new factory container.
     *
     * @param  Faker        $faker
     * @param  string|null  $pathToFactories
     * @param  Holloway|null  $manager
     * @return static
     *
     * @throws InvalidArgumentException
     */
    public static function construct(Faker $faker, $pathToFactories = null, ?Holloway $manager = null)
    {
        if ($manager === null) {
            $container = Container::getInstance();

            if (! $container->bound(Holloway::class)) {
                throw new InvalidArgumentException('No Holloway manager was given and none is bound in the container.');
            }

            $manager = $container->make(Holloway::class);
        }

        $pathToFactories = $pathToFactories ?: database_path('factories');

        return (new static($faker, $manager))->load($pathToFactories);
    }

    /**
     * Create a builder for the given entity.
     *
     * @param  string  $class
     * @return FactoryBuilder
     */
    public function of($class)
    {
        $mapper = $this->manager->getMapper($class);

        return new FactoryBuilder($mapper, $class, $this->definitions, $this->states, $this->afterMaking, $this->afterCreating, $this->faker);
    }

}