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

Holloway's test factories use the legacy Laravel factory API (`laravel/legacy-factories`): definitions are closures registered with `$factory->define()`, and `factory()` builds entities from them. Holloway never touches your entity class to do this:

1. The mapper creates an empty entity with `instantiateEntity()` (no constructor call).
2. Holloway fills it by calling `mapperFill()` on the entity with the definition's attributes. You implement `mapperFill()`; Holloway does not know or care how it sets your properties (see [Entity Hydration](../core-concepts/entity-hydration.md)).
3. `create()` stores it through the mapper's `factoryInsert()`, which calls `store()` unless you override it.

### Defining Factories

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

### Factory Creation

```php
use function CodeSleeve\Holloway\factory;

// Make one entity without storing it
$user = factory(User::class)->make();

// Create (store) one entity
$user = factory(User::class)->create();

// Create several
$users = factory(User::class, 10)->create();

// Apply a state and override attributes
$admin = factory(User::class)->state('admin')->create(['name' => 'Ada']);

// A builder as an attribute value creates the related entity and stores its key
$post = factory(Post::class)->create(['user_id' => factory(User::class)]);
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
