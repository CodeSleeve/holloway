# Persistence Operations

## Table of Contents

- [Timestamp Handling](#timestamp-handling)
- [Core Persistence Methods](#core-persistence-methods)
- [Persistence Lifecycle](#persistence-lifecycle)
- [Timestamp Management](#timestamp-management)
- [Transaction Support](#transaction-support)
- [Factory Integration](#factory-integration)
- [Next Steps](#next-steps)

## Timestamp Handling

When persisting entities, Holloway uses the `currentTime()` method on your mapper to set `created_at`, `updated_at`, and (if using soft deletes) `deleted_at` columns. You can override this method to control how timestamps are generated (e.g., for custom time zones or deterministic tests).


Persistence operations in Holloway handle the storage, updating, and removal of entities through mappers. Unlike Active Record patterns, persistence is explicit and controlled through the mapper, providing clear separation between domain logic and data access.

## Core Persistence Methods

### Store Operations

The `store()` method handles both INSERT and UPDATE operations automatically:
// Example: Customizing timestamp behavior
class MyMapper extends Mapper
{
    protected function currentTime(): \DateTime
    {
        // Always use a fixed time for tests
        return new \DateTime('2020-01-01 00:00:00', new \DateTimeZone('UTC'));
    }
}

```php
$userMapper = Holloway::instance()->getMapper(User::class);

// Create new entity
$user = new User('John Doe', 'john@example.com');

// Persist to database (INSERT)
$userMapper->store($user);
echo $user->getId(); // Auto-generated ID is set on entity

// Modify entity
$user->updateEmail('newemail@example.com');

// Persist changes (UPDATE)
$userMapper->store($user);
```

### Remove Operations

The `remove()` method handles entity deletion:

```php
// Remove single entity
$user = $userMapper->find(1);
$userMapper->remove($user);

// Remove collection of entities
$inactiveUsers = $userMapper->where('active', false)->get();
$userMapper->remove($inactiveUsers);
```

### Batch Operations

Process multiple entities efficiently:

```php
// Store multiple entities
$users = [
    new User('Alice', 'alice@example.com'),
    new User('Bob', 'bob@example.com'),
    new User('Charlie', 'charlie@example.com')
];

$userMapper->store($users); // Wrapped in transaction

// Remove multiple entities
$expiredUsers = $userMapper->where('expires_at', '<', now())->get();
$userMapper->remove($expiredUsers); // Wrapped in transaction
```

## Persistence Lifecycle

### Entity State Detection

Holloway automatically determines whether to INSERT or UPDATE:

```php
// New entity (no ID) → INSERT
$user = new User('John', 'john@example.com');
$userMapper->store($user); // INSERT operation

// Existing entity (has ID) → UPDATE
$existingUser = $userMapper->find(1);
$existingUser->updateName('John Smith');
$userMapper->store($existingUser); // UPDATE operation
```

### Change Detection

Holloway remembers the attributes of each row it loads in the mapper's entity cache, and `store()` compares them with the entity's `dehydrate()` output:

```php
// Load entity (the row's attributes are cached)
$user = $userMapper->find(1);

$user->updateName('John Smith');

// store() issues an UPDATE for the entity
$userMapper->store($user);
// UPDATE users SET id = 1, name = 'John Smith', email = 'john@example.com', ... WHERE id = 1
```

Holloway does not diff individual columns: an update writes **all** dehydrated attributes. The `UPDATE` is skipped only when `dehydrate()` returns an array identical (strict `!==` comparison) to the cached attributes, which in the current implementation is uncommon, so expect an `UPDATE` on every `store()` of an existing entity. See [Entity Caching](../advanced/caching.md#what-store-does-with-it).

## Timestamp Management

### Automatic Timestamps

Holloway automatically manages created_at and updated_at timestamps:

```php
class UserMapper extends Mapper
{
    protected bool $hasTimestamps = true;
    protected string $timestampFormat = 'Y-m-d H:i:s';
    
    // Timestamps are automatically added/updated during persistence
    // created_at: Set on INSERT
    // updated_at: Set on INSERT and UPDATE
}
```

### Custom Timestamp Handling

```php
class UserMapper extends Mapper
{
    protected function currentTime(): DateTime
    {
        // Custom time provider (useful for testing)
        return new DateTime('now', new DateTimeZone('UTC'));
    }
    
    // Optional: Set timestamps on entities during persistence
    protected function setCreatedAtTimestampOnEntity($entity, DateTime $timestamp): void
    {
        $entity->setCreatedAt($timestamp);
    }
    
    protected function setUpdatedAtTimestampOnEntity($entity, DateTime $timestamp): void
    {
        $entity->setUpdatedAt($timestamp);
    }
}
```

### Custom Timestamp Columns

```php
class UserMapper extends Mapper
{
    const CREATED_AT = 'date_created';
    const UPDATED_AT = 'date_modified';
    
    public function getCreatedAtColumnName(): string
    {
        return static::CREATED_AT;
    }
    
    public function getUpdatedAtColumnName(): string
    {
        return static::UPDATED_AT;
    }
}
```

## Transaction Support

### Automatic Transactions

Holloway automatically wraps batch operations in transactions:

```php
// Automatic transaction for collections
$users = [
    new User('Alice', 'alice@example.com'),
    new User('Bob', 'bob@example.com'),
    new User('Charlie', 'charlie@example.com')
];

$userMapper->store($users);
// Equivalent to:
// DB::transaction(function() use ($users, $userMapper) {
//     foreach ($users as $user) {
//         $userMapper->store($user);
//     }
// });
```

## Factory Integration

Holloway's test factories build entities through the entity's mapper and never touch your entity class (no traits, attributes or base class, and no `new Entity(...)`):

1. The mapper creates an empty entity with `instantiateEntity()` (no constructor call).
2. The mapper fills it with `factoryFill($entity, $attributes)`, which calls the `mapperFill()` method that your entities implement unless you override it (see [Entity Hydration](../core-concepts/entity-hydration.md) and [Custom Factory Fill](#custom-factory-fill)).
3. The mapper sets each of its relationships with `factoryFillRelation($entity, $name, $related)`, which calls `factoryFill($entity, [$name => $related])` unless you override it (see [Custom Relationship Fill](#custom-relationship-fill)).
4. `create()` stores it with the mapper's `factoryInsert()`, which calls `store()` unless you override it.

Class-based factories (`CodeSleeve\Holloway\Factories\EntityFactory`) are the primary API. The legacy `$factory->define()` API is still supported (see [Legacy Factories](#legacy-factories)).

### Defining Factories

A factory sets `$entity` and returns the default attributes from `definition()`. State methods return `$this->state(...)`.

```php
use App\Entities\{Post, User};
use CodeSleeve\Holloway\Factories\EntityFactory;

/**
 * @extends EntityFactory<Post>
 */
class PostFactory extends EntityFactory
{
    protected string $entity = Post::class;

    public function definition(): array
    {
        return [
            'author' => UserFactory::new(),                      // a belongs-to relationship: the author AND author_id
            'title'  => $this->faker()->sentence(),
            'slug'   => fn (array $attributes) => Str::slug($attributes['title']),
            'status' => PostStatus::Draft,
        ];
    }

    public function published(): static
    {
        return $this->state(['status' => PostStatus::Published]);
    }
}
```

Values in a definition (or a state, or the attributes you pass to `make()` / `create()`):

- A **Closure** is called with the attributes resolved so far.
- A **factory** under the name of a **belongs-to relationship** of the mapper (`'author'` above) builds the related entity, and the relationship's foreign key (`author_id`) is set to its key. It is **not built at all** when a state, `for()` or the caller sets the foreign key or the relationship itself, so overriding a parent never leaves a stray row.
- A factory under any other name (for example `'author_id' => UserFactory::new()`) is created by `create()` and becomes the **key** of the entity it creates. It is not built when the attribute is overridden. (For `make()`, see [Building Entities](#building-entities).)
- An **entity** under the name of a belongs-to relationship also sets the foreign key, unless the foreign key is set explicitly.

A factory used as a value must build a single entity (no `count()`).

`faker()` returns the `Faker\Generator` bound in the container, or a shared default generator.

### Building Entities

```php
$post  = PostFactory::new()->make();             // a Post, built in memory: no query at all
$post  = PostFactory::new()->create();           // a Post, stored through the mapper's factoryInsert()
$posts = PostFactory::new()->count(3)->create(); // a Collection of 3 Posts
$attrs = PostFactory::new()->raw();              // the resolved attributes of one Post

$post = PostFactory::new()->published()->create(['title' => 'Hello']);
```

`make()` and `create()` always return **one entity**. `count(n)` returns a `CountedFactory`, whose `make()` and `create()` always return a **`Collection`** (`count(1)` gives a collection of one, `count(0)` an empty one). A `CountedFactory` takes every modifier below and the factory's own state methods, and keeps its count:

```php
$posts = PostFactory::new()->count(3)->published()->for($user)->create();   // Collection<int, Post>
```

Every modifier returns a new factory and leaves the one it was called on unchanged, so a factory can be shared:

```php
$drafts = PostFactory::new();
$published = $drafts->published();   // $drafts still makes drafts
```

#### `make()` builds the whole object graph in memory

`make()` never touches the database. The entity's `for()` parents, its nested factories, its `has()` children and its `hasAttached()` entities are all **made**, not created, and linked to each other **by object**: `$user->posts[0]->author === $user`. This makes whole aggregates available to fast unit tests with no database.

- A made entity has no key, so a **foreign key is only set when the parent already has one**: an existing entity given to `for()` or `recycle()`, or an `id` you pass. Otherwise the foreign key is left out of the attributes (not set to `null`).
- A nested factory under a foreign key name (`'author_id' => UserFactory::new()`) has no key to give, so the attribute is left out and the made entity is set as the belongs-to relationship that uses that foreign key, if the mapper has exactly one.
- A relationship that you didn't ask for with `has()` or `hasAttached()` is **not set at all** (it stays as your entity leaves it), rather than being set to an empty collection.
- `hasAttached()` pivot attributes aren't used, because no pivot row is inserted.

`create()` builds the same graph and stores it: parents first (because their keys are needed), then the entity, then its children.

`raw()` (one array) and `count(n)->raw()` (a list of arrays) return the resolved attributes. Like `create()`, they **create** the nested factories and `for()` factories, because the foreign keys need their keys; the attribute under a relationship name holds that stored entity.

#### Modifiers

| Method | What it does |
| --- | --- |
| `state(array\|Closure)` | Merges attributes over the definition; a Closure receives the attributes so far and returns attributes. States apply in the order they are added. |
| `sequence(...$states)` | States that take turns, one per entity: `sequence(['status' => 'a'], ['status' => 'b'])`. A Closure receives the index of the entity in the build (from 0) and the attributes so far: `sequence(fn (int $index) => ['title' => "Post $index"])`. |
| `count(int)` | Returns a `CountedFactory` that builds that many entities (see above). |
| `for($parent, ?string $relationship)` | Sets a belongs-to parent: its key **and** the relation. `$parent` is an entity, or a factory that is built once per build and shared by all the entities of the build. |
| `for('relationship', $state = [])` | The same, with the parent built by the factory that the related entity's mapper declares (see [Relationships by Name](#relationships-by-name)). |
| `has($factory, ?string $relationship)` | Builds children through a has-one or has-many relationship for each entity (give the factory a `count()` for several), with the entity's key, and fills the entity's relation with them (the entity for has-one, a `Collection` for has-many). When the child's mapper has one belongs-to relationship back through the same foreign key, each child's relation is set to the entity too. |
| `has('relationship', ?int $count, $state = [])` | The same, with the children built by the factory that the related entity's mapper declares: `has('posts')` builds one, `has('posts', 3)` three. |
| `hasAttached($factory, array $pivot = [], ?string $relationship)` | Builds related entities through a belongs-to-many relationship for each entity, inserts a pivot row for each (plus the `$pivot` columns) when creating, and fills the entity's relation with them. When the related mapper has one belongs-to-many relationship back through the same pivot table, it is filled with the entity too. |
| `hasAttached('relationship', ?int $count, array $pivot = [], $state = [])` | The same, with the related entities built by the factory that the related entity's mapper declares. |
| `recycle($entityOrCollection)` | Uses the given existing entities instead of building new ones wherever an entity of their class is needed: nested factories, `for()` factories and the parents of `has()` children, all the way down. With several entities of a class, one is picked at random each time. |
| `afterMaking(Closure)` / `afterCreating(Closure)` | Called with each entity after it is made (by `make()` and `create()`, before its children are built), or after it is stored and its children are created. |

```php
// A post by an existing user (no new user row)
$post = PostFactory::new()->for($user)->create();

// Five posts that share the existing user wherever one is needed
$posts = PostFactory::new()->count(5)->recycle($user)->create();

// A user with three published posts: each post gets user_id, and $user->posts is filled
$user = UserFactory::new()->has(PostFactory::new()->count(3)->published(), 'posts')->create();

// A post with two tags and a pivot row for each
$post = PostFactory::new()->hasAttached(TagFactory::new()->count(2), ['pinned' => true], 'tags')->create();

// Sequences
$posts = PostFactory::new()->count(4)->sequence(['status' => 'draft'], ['status' => 'published'])->make();
```

The relationship names and keys come from the mapper's relationships. When you give a factory and no name, the factory uses the only relationship of the right kind to the related entity class; if there is none, or more than one, or the name is unknown, it throws (an `UknownRelationshipException` for a missing relationship, an `InvalidArgumentException` for one of the wrong kind or an ambiguous one). Custom relationships are not supported by factories.

#### Storing

When the mapper uses Holloway's own `factoryInsert()` and `store()`, `create()` passes all the entities of a build to `factoryInsert()` in one call, so `store()` saves them in one transaction. Each entity is still inserted on its own, fires its own persistence events (`storing`, `creating`, `created`, `stored`) and gets its key before children are built and `afterCreating` runs. A mapper that overrides `factoryInsert()` or `store()` is given each entity on its own.

### Relationships by Name

When the related entity's mapper declares its factory, give `for()`, `has()` and `hasAttached()` the name of the relationship instead of a factory. The mapper knows the related entity, and that entity's mapper knows its factory:

```php
class UserMapper extends Mapper
{
    protected ?string $factory = UserFactory::class;

    public function defineRelations(): void
    {
        $this->hasMany('posts', Post::class, 'author_id');
    }
}

$user = UserFactory::new()->has('posts', 3)->create();                              // three posts
$user = UserFactory::new()->has('posts', 2, ['status' => PostStatus::Published])->make();
$post = PostFactory::new()->for('author', ['name' => 'Ada'])->create();
$post = PostFactory::new()->hasAttached('tags', 2, ['pinned' => true])->create();     // count, pivot, then a state
```

A state is an array or a Closure, as `state()` takes. If the related entity's mapper declares no factory, a `LogicException` names that mapper and asks you to set its `$factory` property.

### Configuring Every New Factory

Override `configure()` to give every new factory defaults, such as a rule of the aggregate that every entity must follow. `new()` calls it once; the copies that modifiers return don't call it again.

```php
/**
 * @extends EntityFactory<Tenant>
 */
class TenantFactory extends EntityFactory
{
    protected string $entity = Tenant::class;

    public function definition(): array
    {
        return ['name' => $this->faker()->company()];
    }

    // Every tenant must have a features record.
    protected function configure(): static
    {
        return $this->has('features', 1, ['helpdesk_enabled' => true]);
    }
}

$tenant = TenantFactory::new()->create();   // a tenant and its features row
$tenant = TenantFactory::new()->make();     // a tenant and its features, in memory, with no query
$tenants = TenantFactory::new()->count(3)->create();   // each tenant gets its own features
```

Unlike a legacy `afterCreating()` callback, the rule holds for `make()` too, and for `count()`.

`for()`, `has()` and `hasAttached()` called in `configure()` are **defaults**:

- A later `has()` or `hasAttached()` on the same relationship **replaces** that relationship's default children instead of adding to them: `TenantFactory::new()->has('features', 1, ['helpdesk_enabled' => false])` gives one features record, not two. Outside `configure()`, repeated calls add up as usual: `->has('pups', 2)->has('pups', 1)` gives three.
- A later `for()` on the same relationship replaces a default parent, and so does a state or an override that sets the relationship or its foreign key (`create(['team_id' => $team->id])`). The default parent is then not built at all.

`afterMaking()` and `afterCreating()` callbacks added in `configure()` run before the ones added later. The factories that a factory builds through relationship names, and nested factories (`UserFactory::new()` in a definition), are made with `new()`, so their own `configure()` runs too. A default parent is built by its own factory, so it gets that factory's defaults as well: a team built as a user's default parent also gets the default members of `TeamFactory::configure()`.

Two factories can point at each other: `TenantFactory` can have `has('features')` while `FeaturesFactory` has `for('tenant')`. When the tenant builds its features, it gives them itself through their `tenant` relationship, which replaces their default tenant. But a `configure()` that always builds its own kind of entity again (a has() or for() that leads back to the same factory every time) never ends, so don't write one.

### Finding a Factory from the Mapper

A mapper may declare the factory of its entities. The `factory()` helper then returns a new instance of it, and `for()`, `has()` and `hasAttached()` use it for relationships given by name:

```php
class PostMapper extends Mapper
{
    protected ?string $factory = PostFactory::class;
}

use function CodeSleeve\Holloway\factory;

factory(Post::class);                   // PostFactory::new()
factory(Post::class, 3)->create();      // PostFactory::new()->count(3)->create(): a Collection
```

Without a declared factory, `factory()` returns a legacy builder for the definition registered with the `CodeSleeve\Holloway\Factory` bound in the container. `src/Helpers.php` (which defines `factory()`) is not autoloaded by Holloway, so add it to the `autoload.files` of your application if you use the helper.

So that calls written for the legacy API keep working when you move an entity to a class-based factory, `factory(Class, $amount)` returns a `CountedFactory`, and the class-based factory accepts `state('name')` / `states('a', 'b')` with strings, which call the factory's state methods of that name (`state('published')` calls `published()`). Class-based factories have no `times()`: use `count()`. Unlike a legacy builder, a class-based factory is immutable: `$builder->count(3); $builder->create();` must become `$builder->count(3)->create();`.

### Legacy Factories

The legacy Laravel factory API (`laravel/legacy-factories`) is still supported and runs on the same engine:

```php
use App\Entities\User;
use Faker\Generator as Faker;

$factory->define(User::class, function (Faker $faker, array $attributes) {
    return [
        'name' => $faker->name,
        'email' => $faker->unique()->safeEmail,
        'role' => UserRole::User,
    ];
});

$factory->state(User::class, 'admin', ['role' => UserRole::Admin]);

$factory->afterCreating(User::class, function (User $user, Faker $faker) {
    // runs once for each stored user
});
```

```php
use function CodeSleeve\Holloway\factory;

$user  = factory(User::class)->make();
$user  = factory(User::class)->create();
$users = factory(User::class, 10)->create();
$admin = factory(User::class)->state('admin')->create(['name' => 'Ada']);
$users = factory(User::class)->createMany([['name' => 'Ada'], ['name' => 'Grace']]);

// A builder (or a class-based factory) as an attribute value creates the related entity and stores its key
$post = factory(Post::class)->create(['user_id' => factory(User::class)]);
```

Legacy builders behave as they always have: they are mutable, the definition and callable states receive the caller's attributes, `states()` replaces the active states, and `create()` passes the entity (or, with an amount, the whole collection) to `factoryInsert()` in one call. They also fill entities through `factoryFill()`.

A legacy builder can be passed to `for()`, `has()` and `hasAttached()`, or used as an attribute of a class-based factory; `toEntityFactory()` turns a builder into a class-based factory (a `CountedFactory` when the builder has an amount). A legacy builder's own `make()` still creates the related entities of builder attributes, as it always did. A legacy definition that creates its related entities itself (`factory(Team::class)->create()->id` inside the closure) still does so before `for()` sets the parent, so prefer a class-based factory with a nested factory there.

### Custom Factory Fill

Override `factoryFill()` when an entity is filled some other way than `mapperFill()`, for example an entity that has no `mapperFill()` method:

```php
class InvoiceMapper extends Mapper
{
    public function factoryFill($entity, array $attributes)
    {
        $this->hydrateProperties($entity, $attributes);   // however this mapper sets an Invoice's properties

        return $entity;
    }
}
```

### Custom Relationship Fill

Class-based factories set each relationship of an entity with `factoryFillRelation($entity, $relationship, $related)`: belongs-to parents (from `for()`, a nested factory or an entity under the relationship's name), `has()` and `hasAttached()` children, and each child's relationship back to its parent. `$related` is an entity, a `Collection` (for has-many and belongs-to-many) or `null`. By default it calls `factoryFill($entity, [$relationship => $related])`, so the entity's `mapperFill()` is called a second time with only that relationship. Override it when your entities set relationships another way:

```php
class OrderMapper extends Mapper
{
    public function factoryFillRelation($entity, string $relationship, $related)
    {
        match ($relationship) {
            'lines'    => $entity->replaceLines($related->all()),
            'customer' => $this->setProperty($entity, 'customer', $related),
            default    => parent::factoryFillRelation($entity, $relationship, $related),
        };

        return $entity;
    }
}
```

Legacy builders don't use this hook: they pass everything, relationships included, to `factoryFill()` in one call.

### Custom Factory Insert

Override `factoryInsert()` to store factory entities another way. A class-based factory gives an overriding mapper each entity of a build on its own; a legacy builder with an amount gives it the whole collection in one call, as it always has.

```php
class UserMapper extends Mapper
{
    public function factoryInsert($entity): bool
    {
        // Custom logic for factory creation
        // By default, this just calls store()
        
        // Example: Skip validation for test data
        $this->skipValidation = true;
        $result = $this->store($entity);
        $this->skipValidation = false;
        
        return $result;
    }
}
```

## Next Steps

- **[Scopes](./scopes.md)** - Master global and local query scopes
- **[Soft Deletes](../advanced/soft-deletes.md)** - Implement soft deletion functionality
- **[Events & Hooks](../advanced/events.md)** - Advanced lifecycle event handling
