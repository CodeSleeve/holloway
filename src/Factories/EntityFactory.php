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
 * fills it with the resolved attributes, factoryFillRelation() sets each of its relationships and factoryInsert()
 * stores it. The factory never touches the entity itself.
 *
 * make() and create() return a single entity. count() returns a CountedFactory, whose make() and create() return a
 * Collection.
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
     * @var list<array<string, mixed>|Closure|Sequence>
     */
    protected array $states = [];

    /**
     * The belongs-to parents given with for(): [relationship name, relationship, entity or factory (or a Closure that
     * returns the factory), whether it is a default given in configure()].
     *
     * @var list<array{string, BelongsTo, object, bool}>
     */
    protected array $parents = [];

    /**
     * The children given with has() and hasAttached(): [relationship name, relationship, factory (or a Closure that
     * returns it), count (null for a single entity), pivot attributes, whether it is a default given in configure()].
     *
     * @var list<array{string, HasOne|HasMany|BelongsToMany, EntityFactory<*>|Closure(): EntityFactory<*>, int|null, array<string, mixed>, bool}>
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

    /**
     * Whether configure() is running (only new() calls it): for(), has() and hasAttached() then add defaults.
     */
    protected bool $configuring = false;

    private static ?Faker $defaultFaker = null;

    final public function __construct()
    {
        //
    }

    /**
     * Create a new factory, configured by configure().
     */
    public static function new() : static
    {
        $factory = new static();
        $factory->configuring = true;

        $factory = $factory->configure();
        $factory->configuring = false;

        return $factory;
    }

    /**
     * Configure every new factory: new() calls this once, and copies made by the modifiers don't call it again.
     * Return $this with modifiers applied, for example a rule of the aggregate that every entity must follow:
     *
     *     return $this->has('features', 1, ['helpdesk_enabled' => true]);
     *
     * for(), has() and hasAttached() called here are defaults. A later has() or hasAttached() on the same relationship
     * replaces that relationship's default children (instead of adding to them), and a later for() on the same
     * relationship, or a state or override that sets the relationship or its foreign key, replaces the default parent.
     * afterMaking() and afterCreating() callbacks added here run before the ones added later.
     *
     * A configure() that builds its own kind of entity by default (has() or for() leading back to this factory every
     * time) recurses without end.
     */
    protected function configure() : static
    {
        return $this;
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
     * Return a factory that builds the given number of entities: its make() and create() return a Collection. It
     * takes all the modifiers of this factory, and its state methods, and keeps the count.
     *
     * @return CountedFactory<TEntity, static>
     */
    public function count(int $count) : CountedFactory
    {
        return new CountedFactory($this, $count);
    }

    /**
     * Set the belongs-to parent of the entities: its key and the relationship. An entity is used as it is; a factory
     * is built once per build (made by make(), created by create()) and shared by every entity of the build.
     *
     * Give the name of a belongs-to relationship instead to use the factory that the related entity's mapper declares
     * (its $factory property), optionally with a state for it: for('pack') or for('pack', ['name' => 'Wolves']).
     *
     * @param  object|string                                $parent  An entity, an EntityFactory, a legacy FactoryBuilder, or a relationship name
     * @param  string|array<string, mixed>|Closure|null     $relationshipOrState  With an entity or a factory: the belongs-to relationship name (found
     *                                                                            from the parent's class if not given). With a relationship name: a state for the parent's factory.
     */
    public function for(object|string $parent, string|array|Closure|null $relationshipOrState = null) : static
    {
        if (is_string($parent)) {
            if (is_string($relationshipOrState)) {
                throw new InvalidArgumentException(static::class . "::for(): give a relationship name or a parent, not two relationship names.");
            }

            /** @var BelongsTo $found */
            $found = $this->namedRelationship('for', $parent, [BelongsTo::class]);

            return $this->withParent($parent, $found, $this->relatedFactory('for', $found, $relationshipOrState));
        }

        if ($relationshipOrState !== null && !is_string($relationshipOrState)) {
            throw new InvalidArgumentException(
                static::class . "::for(): a state can only be given with a relationship name (for('pack', [...])); apply it to the parent's factory instead."
            );
        }

        $parent = $parent instanceof FactoryBuilder ? $parent->toEntityFactory() : $parent;

        if ($parent instanceof CountedFactory) {
            throw new InvalidArgumentException(static::class . '::for(): the parent factory has a count; a parent must be a single entity.');
        }

        $relatedEntity = $parent instanceof self ? $parent->getEntityClassName() : get_class($parent);

        /** @var BelongsTo $found */
        [$name, $found] = $this->findRelationship('for', $relatedEntity, $relationshipOrState, [BelongsTo::class]);

        return $this->withParent($name, $found, $parent);
    }

    /**
     * Build children through a has-one or has-many relationship for each entity (after it is stored, by create()).
     * The children get the entity's key (when it has one) and the entity's relation is filled with them.
     *
     * Give the name of the relationship instead of a factory to use the factory that the related entity's mapper
     * declares (its $factory property): has('pups') makes one child, has('pups', 3) makes three, and
     * has('pups', 3, ['coat' => 'white']) applies a state (an array or a Closure) to them.
     *
     * @param  EntityFactory<*>|CountedFactory<*, *>|FactoryBuilder|string  $factory  A factory (with a count for many
     *                                                                                   children), or a relationship name
     * @param  string|int|null                              $relationshipOrCount  With a factory: the relationship name (found from the factory's
     *                                                                            entity if not given). With a relationship name: the number of children.
     * @param  array<string, mixed>|Closure                 $state                With a relationship name: a state for the children's factory
     */
    public function has(EntityFactory|CountedFactory|FactoryBuilder|string $factory, string|int|null $relationshipOrCount = null, array|Closure $state = []) : static
    {
        if (is_string($factory)) {
            if (is_string($relationshipOrCount)) {
                throw new InvalidArgumentException(static::class . "::has(): with a relationship name, the second argument is the number of children.");
            }

            /** @var HasOne|HasMany $found */
            $found = $this->namedRelationship('has', $factory, [HasOne::class, HasMany::class]);

            return $this->withChildren($factory, $found, $this->relatedFactory('has', $found, $state), $relationshipOrCount, []);
        }

        if (is_int($relationshipOrCount) || $state !== []) {
            throw new InvalidArgumentException(
                static::class . "::has(): a count and a state can only be given with a relationship name (has('pups', 3, [...])); use count() and state() on the factory instead."
            );
        }

        [$factory, $count] = static::uncounted($factory);

        /** @var HasOne|HasMany $found */
        [$name, $found] = $this->findRelationship('has', $factory->getEntityClassName(), $relationshipOrCount, [HasOne::class, HasMany::class]);

        return $this->withChildren($name, $found, $factory, $count, []);
    }

    /**
     * Build related entities through a belongs-to-many relationship for each entity and fill the entity's relation
     * with them. create() also inserts a pivot row (with the given extra pivot attributes) for each of them.
     *
     * Give the name of the relationship instead of a factory to use the factory that the related entity's mapper
     * declares (its $factory property): hasAttached('tags'), hasAttached('tags', 2, ['pinned' => true]) or
     * hasAttached('tags', 2, [], ['name' => 'php']) (with a state, an array or a Closure, for the related entities).
     *
     * @param  EntityFactory<*>|CountedFactory<*, *>|FactoryBuilder|string  $factory  A factory (with a count for many
     *                                                                                   related entities), or a relationship name
     * @param  array<string, mixed>|int|null                $pivotOrCount    With a factory: the pivot attributes. With a relationship name: the number of related entities.
     * @param  string|array<string, mixed>|null             $relationshipOrPivot  With a factory: the relationship name (found from the factory's entity if not
     *                                                                       given). With a relationship name: the pivot attributes.
     * @param  array<string, mixed>|Closure                 $state           With a relationship name: a state for the related entities' factory
     */
    public function hasAttached(
        EntityFactory|CountedFactory|FactoryBuilder|string $factory,
        array|int|null $pivotOrCount = null,
        string|array|null $relationshipOrPivot = null,
        array|Closure $state = []
    ) : static {
        if (is_string($factory)) {
            if (is_array($pivotOrCount) || is_string($relationshipOrPivot)) {
                throw new InvalidArgumentException(
                    static::class . "::hasAttached(): with a relationship name, the arguments are the count, the pivot attributes and a state (hasAttached('tags', 2, [...], [...]))."
                );
            }

            /** @var BelongsToMany $found */
            $found = $this->namedRelationship('hasAttached', $factory, [BelongsToMany::class]);

            return $this->withChildren($factory, $found, $this->relatedFactory('hasAttached', $found, $state), $pivotOrCount, $relationshipOrPivot ?? []);
        }

        if (is_int($pivotOrCount) || is_array($relationshipOrPivot) || $state !== []) {
            throw new InvalidArgumentException(
                static::class . "::hasAttached(): a count and a state can only be given with a relationship name (hasAttached('tags', 2, [...])); use count() and state() on the factory instead."
            );
        }

        [$factory, $count] = static::uncounted($factory);

        /** @var BelongsToMany $found */
        [$name, $found] = $this->findRelationship('hasAttached', $factory->getEntityClassName(), $relationshipOrPivot, [BelongsToMany::class]);

        return $this->withChildren($name, $found, $factory, $count, $pivotOrCount ?? []);
    }

    /**
     * Return a copy with the given for() parent. Outside configure(), it replaces a default parent of the same
     * relationship.
     */
    protected function withParent(string $name, BelongsTo $relationship, object $parent) : static
    {
        $factory = clone $this;

        if (!$this->configuring) {
            $factory->parents = array_values(array_filter($factory->parents, fn(array $given) => !($given[3] && $given[0] === $name)));
        }

        $factory->parents[] = [$name, $relationship, $parent, $this->configuring];

        return $factory;
    }

    /**
     * Return a copy with the given has() or hasAttached() children. Outside configure(), they replace the default
     * children of the same relationship.
     *
     * @param  EntityFactory<*>|Closure(): EntityFactory<*>  $factory
     * @param  array<string, mixed>                         $pivot
     */
    protected function withChildren(string $name, HasOne|HasMany|BelongsToMany $relationship, EntityFactory|Closure $factory, ?int $count, array $pivot) : static
    {
        $clone = clone $this;

        if (!$this->configuring) {
            $clone->children = array_values(array_filter($clone->children, fn(array $given) => !($given[5] && $given[0] === $name)));
        }

        $clone->children[] = [$name, $relationship, $factory, $count, $pivot, $this->configuring];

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
     * Return the resolved attributes of the entity. Nested factories and for() factories are created (stored),
     * because their keys are needed.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function raw(array $overrides = []) : array
    {
        return $this->rawAttributes(null, $overrides)[0];
    }

    /**
     * Make the entity without touching the database. Its for() parents, nested factories, has() children and
     * hasAttached() entities are made too, and linked to it by object. A foreign key is only set when the parent
     * already has a key (an existing or recycled entity).
     *
     * @param  array<string, mixed>  $overrides
     * @return TEntity
     */
    public function make(array $overrides = []) : mixed
    {
        return $this->buildEntities(null, $overrides, false)->first();
    }

    /**
     * Make the entity and store it through the mapper's factoryInsert(). Its for() parents and nested factories are
     * created first; its has() and hasAttached() children are created after it.
     *
     * @param  array<string, mixed>  $overrides
     * @return TEntity
     */
    public function create(array $overrides = []) : mixed
    {
        return $this->buildEntities(null, $overrides, true)->first();
    }

    /**
     * Return the resolved attributes of each entity of a build. CountedFactory::raw() and raw() call this.
     *
     * @internal
     *
     * @param  int|null              $count  The number of entities; null for a single entity
     * @param  array<string, mixed>  $overrides
     * @return list<array<string, mixed>>
     */
    public function rawAttributes(?int $count, array $overrides) : array
    {
        $amount = $count === null ? 1 : max(0, $count);
        $parents = $amount > 0 ? $this->resolveParents(true) : [];
        $attributes = [];

        for ($index = 0; $index < $amount; $index++) {
            $attributes[] = $this->attributesFor($overrides, $index, $parents, true);
        }

        return $attributes;
    }

    /**
     * Build the entities: make them, and when $persist is true store them too. CountedFactory::make() and create()
     * (and make() and create()) call this.
     *
     * @internal
     *
     * @param  int|null              $count  The number of entities; null for a single entity
     * @param  array<string, mixed>  $overrides
     * @return Collection<int, TEntity>
     */
    public function buildEntities(?int $count, array $overrides, bool $persist) : Collection
    {
        $amount = $count === null ? 1 : max(0, $count);
        $mapper = $this->mapper();
        $parents = $amount > 0 ? $this->resolveParents($persist) : [];
        $entities = new Collection();

        for ($index = 0; $index < $amount; $index++) {
            $attributes = $this->attributesFor($overrides, $index, $parents, $persist);
            $entity = $mapper->instantiateEntity($attributes);
            $this->fill($entity, $attributes);

            $entities->push($entity);
        }

        $this->callAfter($this->afterMaking, $entities);

        if ($persist) {
            $this->persist($entities, $count);
        }

        $this->buildChildren($entities, $persist);

        if ($persist) {
            $this->callAfter($this->afterCreating, $entities);
        }

        return $entities;
    }

    /**
     * Fill an entity that was just instantiated: its relationships (the attributes named after a relationship of the
     * mapper) through the mapper's factoryFillRelation(), one at a time, and everything else through factoryFill().
     *
     * @param  TEntity               $entity
     * @param  array<string, mixed>  $attributes
     */
    protected function fill(mixed $entity, array $attributes) : void
    {
        $mapper = $this->mapper();
        $relations = array_filter($attributes, fn($key) => $mapper->hasRelationship((string) $key), ARRAY_FILTER_USE_KEY);

        $mapper->factoryFill($entity, array_diff_key($attributes, $relations));

        foreach ($relations as $name => $related) {
            $mapper->factoryFillRelation($entity, (string) $name, $related);
        }
    }

    /**
     * Store the entities that were made. When the mapper uses Holloway's own factoryInsert() and store(), the entities
     * of the build are passed to factoryInsert() in one call, so store() saves them in one transaction (each entity is
     * still stored on its own, with its persistence events, and gets its key). A mapper that overrides factoryInsert()
     * or store() gets each entity on its own, as it always has.
     *
     * @param  Collection<int, TEntity>  $entities
     * @param  int|null                  $count  The count of the build; null for a single entity
     */
    protected function persist(Collection $entities, ?int $count) : void
    {
        $mapper = $this->mapper();

        if ($entities->count() > 1 && static::storesCollections($mapper)) {
            $mapper->factoryInsert($entities);

            return;
        }

        foreach ($entities as $entity) {
            $mapper->factoryInsert($entity);
        }
    }

    /**
     * Whether the mapper stores with Mapper's own factoryInsert() and store(), which take a collection of entities.
     *
     * @param  Mapper<mixed>  $mapper
     */
    protected static function storesCollections(Mapper $mapper) : bool
    {
        foreach (['factoryInsert', 'store'] as $method) {
            if ((new ReflectionMethod($mapper, $method))->getDeclaringClass()->getName() !== Mapper::class) {
                return false;
            }
        }

        return true;
    }

    /**
     * Resolve the attributes of the entity at the given index of the build: the definition, the states in order, the
     * for() parents and the overrides, and then the Closures and nested factories they hold. A nested parent factory
     * in the definition is not built when a state, for() or the caller sets its foreign key.
     *
     * @param  array<string, mixed>  $overrides
     * @param  list<array{string, BelongsTo, Closure(): object, bool}>  $parents
     * @param  bool  $persist  Whether nested factories are created (true) or only made (false)
     * @return array<string, mixed>
     */
    protected function attributesFor(array $overrides, int $index, array $parents, bool $persist) : array
    {
        $attributes = $this->definition();
        $explicit = [];

        foreach ($this->states as $state) {
            $stateAttributes = $this->stateAttributes($state, $index, $attributes);

            $attributes = array_merge($attributes, $stateAttributes);
            $explicit = [...$explicit, ...array_keys($stateAttributes)];
        }

        [$attributes, $parentKeys] = $this->applyParents($attributes, $parents, [...$explicit, ...array_keys($overrides)]);

        $attributes = array_merge($attributes, $overrides);
        $explicit = [...$explicit, ...$parentKeys, ...array_keys($overrides)];

        return $this->expandAttributes($attributes, $explicit, $persist);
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
     * Set the relation of each for() parent, and its key when it has one. Returns the attributes and the names of the
     * attributes that for() sets (the foreign key counts as set even when the parent has no key yet). A default parent
     * (from configure()) is left out, and not built at all, when its relationship or foreign key is set explicitly.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{string, BelongsTo, Closure(): object, bool}>  $parents
     * @param  list<int|string>  $given  The attributes that states and the caller set
     * @return array{array<string, mixed>, list<string>}
     */
    protected function applyParents(array $attributes, array $parents, array $given = []) : array
    {
        $explicit = [];

        foreach ($parents as [$name, $relationship, $resolve, $default]) {
            if ($default && array_intersect([$name, $relationship->getForeignKeyName()], $given)) {
                continue;
            }

            $parent = $resolve();
            $attributes = static::withForeignKey($attributes, $relationship, $parent);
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
     * When only making ($persist is false), nested factories are made, not created. A made entity has no key, so the
     * foreign key is left out; an attribute that would get the key of a made entity is left out too, and the entity is
     * set as the belongs-to relationship that uses the attribute as its foreign key, if there is exactly one.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<int|string>      $explicit  The attributes set after the definition: by states, for() or the caller
     * @return array<string, mixed>
     */
    protected function expandAttributes(array $attributes, array $explicit, bool $persist = true) : array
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

            if ($value instanceof CountedFactory) {
                throw new InvalidArgumentException(
                    static::class . ": the factory for [$key] has a count; a related factory must make a single entity."
                );
            }

            $relationship = $mapper->hasRelationship((string) $key) ? $mapper->getRelationship((string) $key) : null;
            $relationship = $relationship instanceof BelongsTo ? $relationship : null;
            $keyIsExplicit = $relationship && in_array($relationship->getForeignKeyName(), $explicit, true);

            if ($value instanceof self) {
                if ($keyIsExplicit) {
                    unset($attributes[$key]);
                    continue;
                }

                $related = $this->resolveFactory($value, (string) $key, $persist);

                if (!$relationship) {
                    unset($attributes[$key]);

                    if (($relatedKey = static::keyOf($related)) !== null) {
                        $attributes[$key] = $relatedKey;
                    }

                    $byKey = $persist ? null : $this->belongsToByForeignKey((string) $key, get_class($related));

                    if ($byKey !== null && !array_key_exists($byKey, $attributes)) {
                        $attributes[$byKey] = $related;
                    }

                    continue;
                }

                $value = $related;
            }

            $attributes[$key] = $value;

            if ($relationship && is_object($value) && !$keyIsExplicit) {
                $attributes = static::withForeignKey($attributes, $relationship, $value);
            }
        }

        return $attributes;
    }

    /**
     * Return a recycled entity of the factory's class, or else create (or make) one with the factory.
     *
     * @param  EntityFactory<*>  $factory
     */
    protected function resolveFactory(EntityFactory $factory, string $attribute, bool $persist) : object
    {
        $recycled = $this->recycle[$factory->getEntityClassName()] ?? [];

        if ($recycled !== []) {
            return $recycled[array_rand($recycled)];
        }

        $factory = $this->withRecycled($factory);

        return $persist ? $factory->create() : $factory->make();
    }

    /**
     * Return the for() parents of a build, each with a Closure that returns its entity. A parent factory is built the
     * first time its entity is needed, and once per build.
     *
     * @return list<array{string, BelongsTo, Closure(): object, bool}>
     */
    protected function resolveParents(bool $persist) : array
    {
        return array_map(function (array $parent) use ($persist) {
            [$name, $relationship, $entity, $default] = $parent;
            $resolved = null;

            $resolve = function () use (&$resolved, $entity, $name, $persist) : object {
                if ($resolved === null) {
                    $entity = $entity instanceof Closure ? $entity() : $entity;
                    $resolved = $entity instanceof self ? $this->resolveFactory($entity, $name, $persist) : $entity;
                }

                return $resolved;
            };

            return [$name, $relationship, $resolve, $default];
        }, $this->parents);
    }

    /**
     * Build the has() and hasAttached() children of each entity (created when $persist is true, made otherwise) and
     * fill the entity's relations with them. Each child's relationship back to the entity is filled too, when its
     * mapper has exactly one.
     *
     * @param  Collection<int, TEntity>  $entities
     */
    protected function buildChildren(Collection $entities, bool $persist) : void
    {
        if ($this->children === []) {
            return;
        }

        $mapper = $this->mapper();

        foreach ($entities as $entity) {
            $relations = [];

            foreach ($this->children as [$name, $relationship, $factory, $count, $pivot]) {
                $factory = $this->withRecycled($factory instanceof Closure ? $factory() : $factory);

                if ($relationship instanceof BelongsToMany) {
                    $related = $factory->buildEntities($count, [], $persist);

                    if ($persist) {
                        $this->attach($entity, $relationship, $related, $pivot);
                    }

                    $this->fillInverseOfAttached($entity, $relationship, $factory, $related);
                } else {
                    $inverse = $this->inverseOf($relationship, $factory);
                    $key = static::keyOf($entity, $relationship->getLocalKeyName());

                    if ($inverse !== null) {
                        $factory = $factory->for($entity, $inverse);
                    } elseif ($key !== null) {
                        $factory = $factory->state([$relationship->getForeignKeyName() => $key]);
                    }

                    $related = $factory->buildEntities($count, [], $persist);
                }

                $relations[$name] = ($relations[$name] ?? new Collection())->concat($related);
            }

            foreach ($relations as $name => $related) {
                $mapper->factoryFillRelation($entity, $name, $mapper->getRelationship($name) instanceof HasOne ? $related->first() : $related->values());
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
     * Fill the belongs-to-many relationship of each related entity that leads back to the entity through the same
     * pivot table (if its mapper has exactly one) with the entity.
     *
     * @param  EntityFactory<*>         $factory
     * @param  Collection<int, object>  $related
     */
    protected function fillInverseOfAttached(object $entity, BelongsToMany $relationship, EntityFactory $factory, Collection $related) : void
    {
        $relatedMapper = $factory->mapper();
        $inverses = array_keys(array_filter(
            $relatedMapper->getRelationships(),
            fn($inverse) => $inverse instanceof BelongsToMany
                && is_a($this->getEntityClassName(), (string) $inverse->getEntityName(), true)
                && $inverse->getPivotTable() === $relationship->getPivotTable()
                && $inverse->getPivotLocalKeyName() === $relationship->getPivotForeignKeyName()
                && $inverse->getPivotForeignKeyName() === $relationship->getPivotLocalKeyName()
        ));

        if (count($inverses) !== 1) {
            return;
        }

        foreach ($related as $relatedEntity) {
            $relatedMapper->factoryFillRelation($relatedEntity, (string) $inverses[0], new Collection([$entity]));
        }
    }

    /**
     * Return the name of the belongs-to relationship of this factory's mapper that has the given foreign key and leads
     * to the given entity class, if there is exactly one.
     */
    protected function belongsToByForeignKey(string $foreignKey, string $relatedEntity) : ?string
    {
        $found = array_keys(array_filter(
            $this->mapper()->getRelationships(),
            fn($relationship) => $relationship instanceof BelongsTo
                && $relationship->getForeignKeyName() === $foreignKey
                && is_a($relatedEntity, (string) $relationship->getEntityName(), true)
        ));

        return count($found) === 1 ? (string) $found[0] : null;
    }

    /**
     * Set the foreign key of a belongs-to relationship to the key of the parent, or leave it out when the parent has
     * no key yet (an entity that was only made).
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected static function withForeignKey(array $attributes, BelongsTo $relationship, object $parent) : array
    {
        $key = static::keyOf($parent, $relationship->getLocalKeyName());

        if ($key === null) {
            unset($attributes[$relationship->getForeignKeyName()]);
        } else {
            $attributes[$relationship->getForeignKeyName()] = $key;
        }

        return $attributes;
    }

    /**
     * Return the name of the belongs-to relationship on the child's mapper that leads back to this entity through the
     * same foreign key, if there is exactly one.
     *
     * @param  EntityFactory<*>  $factory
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
     * Return the relationship of the given kind with the given name on this factory's mapper.
     *
     * @param  list<class-string<Relationship>>  $kinds
     */
    protected function namedRelationship(string $method, string $name, array $kinds) : Relationship
    {
        $mapper = $this->mapper();

        if (!$mapper->hasRelationship($name)) {
            throw new UknownRelationshipException(
                static::class . "::$method(): the [$name] relationship hasn't been defined on the " . get_class($mapper) . ' mapper.'
            );
        }

        $relationship = $mapper->getRelationship($name);

        if (!array_filter($kinds, fn($kind) => $relationship instanceof $kind)) {
            throw new InvalidArgumentException(
                static::class . "::$method(): the [$name] relationship on the " . get_class($mapper) . ' mapper is a '
                . class_basename($relationship) . " relationship to [{$relationship->getEntityName()}]; $method() needs a "
                . implode(' or ', array_map('class_basename', $kinds)) . ' relationship.'
            );
        }

        return $relationship;
    }

    /**
     * Return a Closure that makes a new instance (through new(), so its configure() runs) of the factory that the
     * mapper of the relationship's entity declares, with the given state applied. The factory is only made when it is
     * needed, so factories whose configure() lead to each other (a has() and the for() back) don't make each other
     * without end. That the mapper declares a factory is checked now.
     *
     * @param  array<string, mixed>|Closure|null  $state
     * @return Closure(): EntityFactory<*>
     */
    protected function relatedFactory(string $method, Relationship $relationship, array|Closure|null $state) : Closure
    {
        $entity = (string) $relationship->getEntityName();
        $mapper = Holloway::instance()->getMapper($entity);
        $factoryClass = $mapper->getFactory();

        if ($factoryClass === null) {
            throw new LogicException(
                static::class . "::$method(): the [{$relationship->getName()}] relationship leads to [$entity], but its mapper, " . get_class($mapper)
                . ', declares no factory. Set the $factory property of ' . get_class($mapper) . " to the class of [$entity]'s factory, or pass a factory instead of the relationship name."
            );
        }

        return static function () use ($factoryClass, $state) : EntityFactory {
            $factory = $factoryClass::new();

            return $state === null || $state === [] ? $factory : $factory->state($state);
        };
    }

    /**
     * Split a factory given to has() or hasAttached() into the factory of one entity and its count (null for one).
     *
     * @param  EntityFactory<*>|CountedFactory<*, *>|FactoryBuilder  $factory
     * @return array{EntityFactory<*>, int|null}
     */
    protected static function uncounted(EntityFactory|CountedFactory|FactoryBuilder $factory) : array
    {
        $factory = $factory instanceof FactoryBuilder ? $factory->toEntityFactory() : $factory;

        return $factory instanceof CountedFactory ? [$factory->getFactory(), $factory->getCount()] : [$factory, null];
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
            $relationship = $this->namedRelationship($method, $name, $kinds);

            if (!$leadsTo($relationship)) {
                throw new InvalidArgumentException(
                    static::class . "::$method(): the [$name] relationship on the " . get_class($mapper) . " mapper leads to [{$relationship->getEntityName()}]; "
                    . "$method() was given a factory or an entity of [$relatedEntity]."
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
     * @template TFactory of EntityFactory<*>
     * @param  TFactory  $factory
     * @return TFactory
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
