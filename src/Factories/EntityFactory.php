<?php

namespace CodeSleeve\Holloway\Factories;

use Closure;
use LogicException;
use ReflectionMethod;
use InvalidArgumentException;
use Faker\Factory as FakerFactory;
use Faker\Generator as Faker;
use Illuminate\Container\Container;
use Illuminate\Support\{Arr, Collection, Str};
use CodeSleeve\Holloway\{FactoryBuilder, Holloway, Mapper};
use CodeSleeve\Holloway\Exceptions\UknownRelationshipException;
use CodeSleeve\Holloway\Relationships\{BelongsTo, BelongsToMany, HasMany, HasOne, Relationship};

/**
 * A class-based test factory for one kind of entity.
 *
 * Every modifier returns a changed copy, so a factory can be shared and built on without being changed. Entities are
 * built through the entity's mapper: instantiateEntity() makes an empty entity (no constructor call), factoryFill()
 * fills it with the resolved attributes and factoryInsert() stores it. The factory never touches the entity itself.
 *
 * @template TEntity = mixed
 */
abstract class EntityFactory
{
    /**
     * The class of the entity that this factory makes.
     *
     * @var class-string<TEntity>
     */
    protected string $entity;

    /**
     * The number of entities to build; null builds a single entity instead of a collection.
     */
    protected ?int $count = null;

    /**
     * @var list<array<string, mixed>|Closure|Sequence>
     */
    protected array $states = [];

    /**
     * The belongs-to parents given with for(): [relationship name, relationship, entity or factory].
     *
     * @var list<array{string, BelongsTo, object}>
     */
    protected array $parents = [];

    /**
     * The children given with has() and hasAttached(): [relationship name, relationship, factory, pivot attributes].
     *
     * @var list<array{string, HasOne|HasMany|BelongsToMany, EntityFactory<object>, array<string, mixed>}>
     */
    protected array $children = [];

    /**
     * Existing entities to use instead of building new ones, keyed by entity class.
     *
     * @var array<class-string, list<object>>
     */
    protected array $recycle = [];

    /**
     * @var list<Closure>
     */
    protected array $afterMaking = [];

    /**
     * @var list<Closure>
     */
    protected array $afterCreating = [];

    protected ?Faker $faker = null;

    private static ?Faker $defaultFaker = null;

    final public function __construct()
    {
        //
    }

    /**
     * Create a new factory.
     */
    public static function new() : static
    {
        return new static();
    }

    /**
     * Return the default attributes of the entity. A value may be a Closure (called with the attributes resolved
     * so far) or another factory (built only when the attribute isn't overridden).
     *
     * @return array<string, mixed>
     */
    abstract public function definition() : array;

    /**
     * Return the Faker generator: the one bound in the container if there is one, or a shared default.
     */
    public function faker() : Faker
    {
        if ($this->faker === null) {
            $container = Container::getInstance();

            $this->faker = $container->bound(Faker::class)
                ? $container->make(Faker::class)
                : (self::$defaultFaker ??= FakerFactory::create());
        }

        return $this->faker;
    }

    /**
     * Return the class of the entity that this factory makes.
     *
     * @return class-string<TEntity>
     */
    public function getEntityClassName() : string
    {
        if (!isset($this->entity)) {
            throw new LogicException(static::class . ' must set the $entity property to the class of the entity it makes.');
        }

        return $this->entity;
    }

    // =======================================================================//
    // Modifiers (each returns a changed copy)
    // =======================================================================//

    /**
     * Add a state: attributes that are merged over the definition, or a Closure that is called with the
     * attributes resolved so far and returns them. A string is the name of a state method on this factory,
     * which lets code written for the legacy API (->state('white')) call ->white().
     *
     * @param  array<string, mixed>|Closure|string  $state
     */
    public function state(array|Closure|string $state) : static
    {
        if (is_string($state)) {
            return $this->namedState($state);
        }

        $factory = clone $this;
        $factory->states[] = $state;

        return $factory;
    }

    /**
     * Apply the named state methods in order (legacy API compatibility).
     *
     * @param  string|array<int, string>  ...$states
     */
    public function states(string|array ...$states) : static
    {
        $factory = $this;

        foreach (Arr::flatten($states) as $state) {
            $factory = $factory->namedState($state);
        }

        return $factory;
    }

    /**
     * Add states that take turns, one per entity built. A Closure is called with the index of the entity in the
     * build (starting at 0) and the attributes resolved so far.
     *
     * @param  array<string, mixed>|Closure  ...$states
     */
    public function sequence(array|Closure ...$states) : static
    {
        $factory = clone $this;
        $factory->states[] = new Sequence(...$states);

        return $factory;
    }

    /**
     * Build the given number of entities (as a collection) instead of a single entity.
     */
    public function count(int $count) : static
    {
        $factory = clone $this;
        $factory->count = $count;

        return $factory;
    }

    /**
     * An alias of count() for code written for the legacy API; null builds a single entity.
     */
    public function times(?int $count) : static
    {
        $factory = clone $this;
        $factory->count = $count;

        return $factory;
    }

    /**
     * Set the belongs-to parent of the entities: its key and the relationship. An entity is used as it is; a factory
     * is built (and stored, because its key is needed) once per build and shared by every entity of the build.
     *
     * @param  object       $parent        An entity, an EntityFactory or a legacy FactoryBuilder
     * @param  string|null  $relationship  The belongs-to relationship name; found from the parent's class if not given
     */
    public function for(object $parent, ?string $relationship = null) : static
    {
        $parent = $parent instanceof FactoryBuilder ? $parent->toEntityFactory() : $parent;
        $relatedEntity = $parent instanceof self ? $parent->getEntityClassName() : get_class($parent);

        /** @var BelongsTo $found */
        [$name, $found] = $this->findRelationship('for', $relatedEntity, $relationship, [BelongsTo::class]);

        $factory = clone $this;
        $factory->parents[] = [$name, $found, $parent];

        return $factory;
    }

    /**
     * Create children through a has-one or has-many relationship after each entity is created. The children get the
     * entity's key and the entity's relation is filled with them. Only create() builds children.
     *
     * @param  EntityFactory<object>|FactoryBuilder  $factory
     */
    public function has(EntityFactory|FactoryBuilder $factory, ?string $relationship = null) : static
    {
        $factory = $factory instanceof FactoryBuilder ? $factory->toEntityFactory() : $factory;

        /** @var HasOne|HasMany $found */
        [$name, $found] = $this->findRelationship('has', $factory->getEntityClassName(), $relationship, [HasOne::class, HasMany::class]);

        $clone = clone $this;
        $clone->children[] = [$name, $found, $factory, []];

        return $clone;
    }

    /**
     * Create related entities through a belongs-to-many relationship after each entity is created, and insert a pivot
     * row (with the given extra pivot attributes) for each of them. Only create() builds them.
     *
     * @param  EntityFactory<object>|FactoryBuilder  $factory
     * @param  array<string, mixed>                  $pivot
     */
    public function hasAttached(EntityFactory|FactoryBuilder $factory, array $pivot = [], ?string $relationship = null) : static
    {
        $factory = $factory instanceof FactoryBuilder ? $factory->toEntityFactory() : $factory;

        /** @var BelongsToMany $found */
        [$name, $found] = $this->findRelationship('hasAttached', $factory->getEntityClassName(), $relationship, [BelongsToMany::class]);

        $clone = clone $this;
        $clone->children[] = [$name, $found, $factory, $pivot];

        return $clone;
    }

    /**
     * Use the given existing entities instead of building new ones wherever this factory (or a factory it builds
     * with) needs an entity of their class: nested factories in definitions, for() factories, and children's parents.
     *
     * @param  object|iterable<object>  $entities  An entity or a collection of entities
     */
    public function recycle(object|iterable $entities) : static
    {
        $factory = clone $this;

        foreach (($entities instanceof Collection || is_array($entities)) ? $entities : [$entities] as $entity) {
            $factory->recycle[get_class($entity)][] = $entity;
        }

        return $factory;
    }

    /**
     * Add a callback that is called with each entity after it is made (by make() and create()).
     */
    public function afterMaking(Closure $callback) : static
    {
        $factory = clone $this;
        $factory->afterMaking[] = $callback;

        return $factory;
    }

    /**
     * Add a callback that is called with each entity after it is stored (and its children are created).
     */
    public function afterCreating(Closure $callback) : static
    {
        $factory = clone $this;
        $factory->afterCreating[] = $callback;

        return $factory;
    }

    // =======================================================================//
    // Building
    // =======================================================================//

    /**
     * Return the resolved attributes of the entity, or a list of them when a count is set. Nested factories and
     * for() factories are stored, as they are by make(), because their keys are needed.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>|list<array<string, mixed>>
     */
    public function raw(array $overrides = []) : array
    {
        $parents = $this->amount() > 0 ? $this->resolveParents() : [];
        $attributes = [];

        for ($index = 0; $index < $this->amount(); $index++) {
            $attributes[] = $this->attributesFor($overrides, $index, $parents);
        }

        return $this->count === null ? $attributes[0] : $attributes;
    }

    /**
     * Make the entity (or a collection of them) without storing it. A parent that is needed for its key (a nested
     * factory or a for() factory) is still stored.
     *
     * @param  array<string, mixed>  $overrides
     * @return TEntity|Collection<int, TEntity>
     */
    public function make(array $overrides = []) : mixed
    {
        return $this->result($this->build($overrides, false));
    }

    /**
     * Make the entity (or a collection of them) and store it through the mapper's factoryInsert(). Then create its
     * has() and hasAttached() children.
     *
     * @param  array<string, mixed>  $overrides
     * @return TEntity|Collection<int, TEntity>
     */
    public function create(array $overrides = []) : mixed
    {
        return $this->result($this->build($overrides, true));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return Collection<int, TEntity>
     */
    protected function build(array $overrides, bool $persist) : Collection
    {
        $mapper = $this->mapper();
        $parents = $this->amount() > 0 ? $this->resolveParents() : [];
        $entities = new Collection();

        for ($index = 0; $index < $this->amount(); $index++) {
            $attributes = $this->attributesFor($overrides, $index, $parents);
            $entity = $mapper->instantiateEntity($attributes);
            $mapper->factoryFill($entity, $attributes);

            $entities->push($entity);
        }

        $this->callAfter($this->afterMaking, $entities);

        if ($persist) {
            $this->persist($entities);
            $this->createChildren($entities);
            $this->callAfter($this->afterCreating, $entities);
        }

        return $entities;
    }

    /**
     * Store the entities that were made. Each entity is passed to the mapper's factoryInsert() on its own.
     *
     * @param  Collection<int, TEntity>  $entities
     */
    protected function persist(Collection $entities) : void
    {
        $mapper = $this->mapper();

        foreach ($entities as $entity) {
            $mapper->factoryInsert($entity);
        }
    }

    /**
     * Resolve the attributes of the entity at the given index of the build: the definition, the states in order, the
     * for() parents and the overrides, and then the Closures and nested factories they hold. A nested parent factory
     * in the definition is not built when a state, for() or the caller sets its foreign key.
     *
     * @param  array<string, mixed>  $overrides
     * @param  list<array{string, BelongsTo, object}>  $parents
     * @return array<string, mixed>
     */
    protected function attributesFor(array $overrides, int $index, array $parents) : array
    {
        $attributes = $this->definition();
        $explicit = [];

        foreach ($this->states as $state) {
            $stateAttributes = $this->stateAttributes($state, $index, $attributes);

            $attributes = array_merge($attributes, $stateAttributes);
            $explicit = [...$explicit, ...array_keys($stateAttributes)];
        }

        [$attributes, $parentKeys] = $this->applyParents($attributes, $parents);

        $attributes = array_merge($attributes, $overrides);
        $explicit = [...$explicit, ...$parentKeys, ...array_keys($overrides)];

        return $this->expandAttributes($attributes, $explicit);
    }

    /**
     * Return the attributes of a state for the entity at the given index of the build.
     *
     * @param  array<string, mixed>|Closure|Sequence  $state
     * @param  array<string, mixed>                   $attributes  The attributes resolved so far
     * @return array<string, mixed>
     */
    protected function stateAttributes(array|Closure|Sequence $state, int $index, array $attributes) : array
    {
        return match (true) {
            $state instanceof Sequence => $state->attributesFor($index, $attributes),
            $state instanceof Closure  => $state($attributes),
            default                    => $state,
        };
    }

    /**
     * Set the key and the relation of each for() parent. Returns the attributes and the names of the attributes set.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{string, BelongsTo, object}>  $parents
     * @return array{array<string, mixed>, list<string>}
     */
    protected function applyParents(array $attributes, array $parents) : array
    {
        $explicit = [];

        foreach ($parents as [$name, $relationship, $parent]) {
            $attributes[$relationship->getForeignKeyName()] = static::keyOf($parent, $relationship->getLocalKeyName());
            $attributes[$name] = $parent;

            $explicit[] = $relationship->getForeignKeyName();
            $explicit[] = $name;
        }

        return [$attributes, $explicit];
    }

    /**
     * Resolve Closures and nested factories (a legacy FactoryBuilder counts as a factory). A nested factory under the
     * name of a belongs-to relationship becomes the related entity and also sets the foreign key, unless the foreign
     * key was given explicitly (then the factory isn't built at all). Under any other name it becomes the key of the
     * entity it builds. An entity under the name of a belongs-to relationship sets the foreign key too, unless the
     * foreign key was given explicitly.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<int|string>      $explicit  The attributes set after the definition: by states, for() or the caller
     * @return array<string, mixed>
     */
    protected function expandAttributes(array $attributes, array $explicit) : array
    {
        $mapper = $this->mapper();

        foreach (array_keys($attributes) as $key) {
            $value = $attributes[$key];

            if ($value instanceof Closure) {
                $value = $value($attributes);
            }

            if ($value instanceof FactoryBuilder) {
                $value = $value->toEntityFactory();
            }

            $relationship = $mapper->hasRelationship((string) $key) ? $mapper->getRelationship((string) $key) : null;
            $relationship = $relationship instanceof BelongsTo ? $relationship : null;
            $keyIsExplicit = $relationship && in_array($relationship->getForeignKeyName(), $explicit, true);

            if ($value instanceof self) {
                if ($keyIsExplicit) {
                    unset($attributes[$key]);
                    continue;
                }

                $related = $this->resolveFactory($value, (string) $key);

                if (!$relationship) {
                    $attributes[$key] = static::keyOf($related);
                    continue;
                }

                $value = $related;
            }

            $attributes[$key] = $value;

            if ($relationship && is_object($value) && !$keyIsExplicit) {
                $attributes[$relationship->getForeignKeyName()] = static::keyOf($value, $relationship->getLocalKeyName());
            }
        }

        return $attributes;
    }

    /**
     * Return a recycled entity of the factory's class, or else create one with the factory.
     *
     * @param  EntityFactory<object>  $factory
     */
    protected function resolveFactory(EntityFactory $factory, string $attribute) : object
    {
        $recycled = $this->recycle[$factory->getEntityClassName()] ?? [];

        if ($recycled !== []) {
            return $recycled[array_rand($recycled)];
        }

        $entity = $this->withRecycled($factory)->create();

        if ($entity instanceof Collection) {
            throw new InvalidArgumentException(
                static::class . ": the factory for [$attribute] makes a collection; a related factory must make a single entity."
            );
        }

        return $entity;
    }

    /**
     * @return list<array{string, BelongsTo, object}>
     */
    protected function resolveParents() : array
    {
        return array_map(function (array $parent) {
            [$name, $relationship, $entity] = $parent;

            return [$name, $relationship, $entity instanceof self ? $this->resolveFactory($entity, $name) : $entity];
        }, $this->parents);
    }

    /**
     * Create the has() and hasAttached() children of each entity and fill the entity's relations with them.
     *
     * @param  Collection<int, TEntity>  $entities
     */
    protected function createChildren(Collection $entities) : void
    {
        if ($this->children === []) {
            return;
        }

        $mapper = $this->mapper();

        foreach ($entities as $entity) {
            $relations = [];

            foreach ($this->children as [$name, $relationship, $factory, $pivot]) {
                $factory = $this->withRecycled($factory);

                if ($relationship instanceof BelongsToMany) {
                    $related = $this->collect($factory->create());
                    $this->attach($entity, $relationship, $related, $pivot);
                } else {
                    $inverse = $this->inverseOf($relationship, $factory);

                    $factory = $inverse !== null
                        ? $factory->for($entity, $inverse)
                        : $factory->state([$relationship->getForeignKeyName() => static::keyOf($entity, $relationship->getLocalKeyName())]);

                    $related = $this->collect($factory->create());
                }

                $relations[$name] = ($relations[$name] ?? new Collection())->concat($related);
            }

            foreach ($relations as $name => $related) {
                $mapper->factoryFill($entity, [$name => $mapper->getRelationship($name) instanceof HasOne ? $related->first() : $related->values()]);
            }
        }
    }

    /**
     * Insert a pivot row for each related entity.
     *
     * @param  Collection<int, object>  $related
     * @param  array<string, mixed>     $pivot
     */
    protected function attach(object $entity, BelongsToMany $relationship, Collection $related, array $pivot) : void
    {
        $connection = $this->mapper()->getConnection();
        $key = static::keyOf($entity, $relationship->getLocalKeyName());

        foreach ($related as $relatedEntity) {
            $connection->table($relationship->getPivotTable())->insert(array_merge([
                $relationship->getPivotLocalKeyName()   => $key,
                $relationship->getPivotForeignKeyName() => static::keyOf($relatedEntity, $relationship->getForeignKeyName()),
            ], $pivot));
        }
    }

    /**
     * Return the name of the belongs-to relationship on the child's mapper that leads back to this entity through the
     * same foreign key, if there is exactly one.
     *
     * @param  EntityFactory<object>  $factory
     */
    protected function inverseOf(HasOne|HasMany $relationship, EntityFactory $factory) : ?string
    {
        $inverses = array_keys(array_filter(
            $factory->mapper()->getRelationships(),
            fn($inverse) => $inverse instanceof BelongsTo
                && is_a($this->getEntityClassName(), $inverse->getEntityName(), true)
                && $inverse->getForeignKeyName() === $relationship->getForeignKeyName()
        ));

        return count($inverses) === 1 ? (string) $inverses[0] : null;
    }

    /**
     * Find the relationship of the given kind to the given entity class on this factory's mapper: the named one, or
     * the only one there is when no name is given.
     *
     * @param  list<class-string<Relationship>>  $kinds
     * @return array{string, Relationship}
     */
    protected function findRelationship(string $method, string $relatedEntity, ?string $name, array $kinds) : array
    {
        $mapper = $this->mapper();
        $kindNames = implode(' or ', array_map('class_basename', $kinds));
        $isKind = fn($relationship) => (bool) array_filter($kinds, fn($kind) => $relationship instanceof $kind);
        $leadsTo = fn($relationship) => is_a($relatedEntity, (string) $relationship->getEntityName(), true);

        if ($name !== null) {
            if (!$mapper->hasRelationship($name)) {
                throw new UknownRelationshipException(
                    static::class . "::$method(): the [$name] relationship hasn't been defined on the " . get_class($mapper) . ' mapper.'
                );
            }

            $relationship = $mapper->getRelationship($name);

            if (!$isKind($relationship) || !$leadsTo($relationship)) {
                throw new InvalidArgumentException(
                    static::class . "::$method(): the [$name] relationship on the " . get_class($mapper) . " mapper is a "
                    . class_basename($relationship) . " relationship to [{$relationship->getEntityName()}]; $method() needs a $kindNames relationship to [$relatedEntity]."
                );
            }

            return [$name, $relationship];
        }

        $found = array_filter($mapper->getRelationships(), fn($relationship) => $isKind($relationship) && $leadsTo($relationship));

        if (count($found) === 1) {
            return [(string) array_key_first($found), reset($found)];
        }

        if ($found === []) {
            throw new UknownRelationshipException(
                static::class . "::$method(): the " . get_class($mapper) . " mapper has no $kindNames relationship to [$relatedEntity]."
            );
        }

        throw new InvalidArgumentException(
            static::class . "::$method(): the " . get_class($mapper) . " mapper has more than one $kindNames relationship to [$relatedEntity] ("
            . implode(', ', array_keys($found)) . '); pass the name of the relationship to use.'
        );
    }

    /**
     * Apply a state method of this factory by its name (a camelCased version of the name is tried too).
     */
    protected function namedState(string $state) : static
    {
        foreach (array_unique([$state, Str::camel($state)]) as $method) {
            if (!method_exists($this, $method)) {
                continue;
            }

            $reflection = new ReflectionMethod($this, $method);

            if ($reflection->isPublic() && !$reflection->isStatic() && $reflection->getNumberOfRequiredParameters() === 0
                && is_subclass_of($reflection->getDeclaringClass()->getName(), self::class)) {
                $factory = $this->$method();

                if ($factory instanceof static) {
                    return $factory;
                }
            }
        }

        throw new InvalidArgumentException("Unable to locate [$state] state for [{$this->getEntityClassName()}].");
    }

    /**
     * @return Mapper<TEntity>
     */
    protected function mapper() : Mapper
    {
        return Holloway::instance()->getMapper($this->getEntityClassName());
    }

    /**
     * @template TRelated of object
     * @param  EntityFactory<TRelated>  $factory
     * @return EntityFactory<TRelated>
     */
    protected function withRecycled(EntityFactory $factory) : EntityFactory
    {
        if ($this->recycle === []) {
            return $factory;
        }

        $factory = clone $factory;
        $factory->recycle = array_merge_recursive($factory->recycle, $this->recycle);

        return $factory;
    }

    /**
     * @param  Collection<int, TEntity>  $entities
     * @return TEntity|Collection<int, TEntity>
     */
    protected function result(Collection $entities) : mixed
    {
        return $this->count === null ? $entities->first() : $entities;
    }

    /**
     * @param  mixed  $result
     * @return Collection<int, object>
     */
    protected function collect($result) : Collection
    {
        return $result instanceof Collection ? $result : new Collection([$result]);
    }

    protected function amount() : int
    {
        return $this->count === null ? 1 : max(0, $this->count);
    }

    /**
     * @param  list<Closure>  $callbacks
     * @param  Collection<int, TEntity>  $entities
     */
    protected function callAfter(array $callbacks, Collection $entities) : void
    {
        foreach ($entities as $entity) {
            foreach ($callbacks as $callback) {
                $callback($entity);
            }
        }
    }

    /**
     * Return the value of the given key column of an entity (its identifier when no column or the primary key is given).
     */
    protected static function keyOf(object $entity, ?string $keyName = null) : mixed
    {
        $mapper = Holloway::instance()->getMapper($entity);

        if ($keyName === null || $keyName === $mapper->getKeyName()) {
            return $mapper->getIdentifier($entity);
        }

        return $mapper->dehydrate($entity)[$keyName] ?? null;
    }
}
