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
3. `create()` stores it with the mapper's `factoryInsert()`, which calls `store()` unless you override it.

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
- A **factory** under the name of a **belongs-to relationship** of the mapper (`'author'` above) is created and becomes the related entity, and the relationship's foreign key (`author_id`) is set to its key. It is **not built at all** when a state, `for()` or the caller sets the foreign key or the relationship itself, so overriding a parent never leaves a stray row.
- A factory under any other name (for example `'author_id' => UserFactory::new()`) is created and becomes the **key** of the entity it creates. It is not built when the attribute is overridden.
- An **entity** under the name of a belongs-to relationship also sets the foreign key, unless the foreign key is set explicitly.

`faker()` returns the `Faker\Generator` bound in the container, or a shared default generator.

### Building Entities

```php
$post  = PostFactory::new()->make();             // not stored (its author is, see below)
$post  = PostFactory::new()->create();           // stored through the mapper's factoryInsert()
$posts = PostFactory::new()->count(3)->create(); // a Collection of 3
$attrs = PostFactory::new()->raw();              // the resolved attributes (parents are created, as by make())

$post = PostFactory::new()->published()->create(['title' => 'Hello']);
```

Every modifier returns a new factory and leaves the one it was called on unchanged, so a factory can be shared:

```php
$drafts = PostFactory::new();
$published = $drafts->published();   // $drafts still makes drafts
```

`make()` leaves the entity unsaved, but a parent that the entity needs a key for (a nested factory or a `for()` factory) is still created, as in Eloquent.

| Method | What it does |
| --- | --- |
| `state(array\|Closure)` | Merges attributes over the definition; a Closure receives the attributes so far and returns attributes. States apply in the order they are added. |
| `sequence(...$states)` | States that take turns, one per entity: `sequence(['status' => 'a'], ['status' => 'b'])`. A Closure receives the index of the entity in the build (from 0) and the attributes so far: `sequence(fn (int $index) => ['title' => "Post $index"])`. |
| `count(int)` | Builds a `Collection` of that many entities instead of one entity. |
| `for($parent, ?string $relationship)` | Sets a belongs-to parent: its key **and** the relation. `$parent` is an entity, or a factory that is created once per build and shared by all the entities of the build. |
| `has($factory, ?string $relationship)` | After each entity is created, creates children through a has-one or has-many relationship with the entity's key, and fills the entity's relation with them (the entity for has-one, a `Collection` for has-many). When the child's mapper has one belongs-to relationship back through the same foreign key, the child's relation is set to the parent too. |
| `hasAttached($factory, array $pivot = [], ?string $relationship)` | After each entity is created, creates related entities through a belongs-to-many relationship, inserts a pivot row for each (plus the `$pivot` columns) and fills the entity's relation with them. |
| `recycle($entityOrCollection)` | Uses the given existing entities instead of creating new ones wherever an entity of their class is needed: nested factories, `for()` factories and the parents of `has()` children, all the way down. With several entities of a class, one is picked at random each time. |
| `afterMaking(Closure)` / `afterCreating(Closure)` | Called with each entity after it is made (by `make()` and `create()`), or after it is stored and its children are created. |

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

`has()` and `hasAttached()` only run on `create()`; `make()` doesn't build children. The relationship names and keys come from the mapper's relationships. When you don't pass a name, the factory uses the only relationship of the right kind to the related entity class; if there is none, or more than one, or the name is unknown, it throws (an `UknownRelationshipException` for a missing relationship, an `InvalidArgumentException` for one of the wrong kind or an ambiguous one). Custom relationships are not supported by factories.

`create()` passes each entity to the mapper's `factoryInsert()` on its own.

### Finding a Factory from the Mapper

A mapper may declare the factory of its entities. The `factory()` helper then returns a new instance of it:

```php
class PostMapper extends Mapper
{
    protected ?string $factory = PostFactory::class;
}

use function CodeSleeve\Holloway\factory;

factory(Post::class);                   // PostFactory::new()
factory(Post::class, 3)->create();      // PostFactory::new()->count(3)->create()
```

Without a declared factory, `factory()` returns a legacy builder for the definition registered with the `CodeSleeve\Holloway\Factory` bound in the container. `src/Helpers.php` (which defines `factory()`) is not autoloaded by Holloway, so add it to the `autoload.files` of your application if you use the helper.

So that calls written for the legacy API keep working when you move an entity to a class-based factory, the class-based factory also accepts `times(?int)` (an alias of `count()`; `null` makes a single entity), and `state('name')` / `states('a', 'b')` with strings, which call the factory's state methods of that name (`state('published')` calls `published()`). Unlike a legacy builder, a class-based factory is immutable: `$builder->times(3); $builder->create();` must become `$builder->times(3)->create();`.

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

A legacy builder can be passed to `for()`, `has()` and `hasAttached()`, or used as an attribute of a class-based factory; `toEntityFactory()` turns a builder into a class-based factory. A legacy definition that creates its related entities itself (`factory(Team::class)->create()->id` inside the closure) still does so before `for()` sets the parent, so prefer a class-based factory with a nested factory there.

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

### Custom Factory Insert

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
