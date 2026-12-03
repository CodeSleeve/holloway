<?php

namespace CodeSleeve\Holloway\Tests\PhpStan\Data\Factories;

use CodeSleeve\Holloway\Tests\Fixtures\Entities\{Pack, Pup};
use CodeSleeve\Holloway\Tests\Fixtures\Factories\{PackFactory, PupFactory};

use function PHPStan\Testing\assertType;

function singleFactories(Pack $pack) : void
{
    // Modifiers keep the concrete factory class, so state methods stay callable.
    assertType(PupFactory::class, PupFactory::new());
    assertType(PupFactory::class, PupFactory::new()->white()->state(['coat' => 'black'])->sequence(['coat' => 'white']));
    assertType(PupFactory::class, PupFactory::new()->for($pack)->for('pack', ['name' => 'Wolves'])->recycle($pack));
    assertType(PackFactory::class, PackFactory::new()->has('pups', 3)->has(PupFactory::new()->count(2)));

    // make() and create() always return a single entity.
    assertType(Pup::class, PupFactory::new()->make());
    assertType(Pup::class, PupFactory::new()->create());
    assertType(Pup::class, PupFactory::new()->white()->for($pack)->create());
    assertType('array<string, mixed>', PupFactory::new()->raw());
    assertType('class-string<' . Pup::class . '>', PupFactory::new()->getEntityClassName());
}

function countedFactories(Pack $pack) : void
{
    $counted = 'CodeSleeve\Holloway\Factories\CountedFactory<' . Pup::class . ', ' . PupFactory::class . '>';
    $collection = 'Illuminate\Support\Collection<int, ' . Pup::class . '>';

    // count() returns a counted factory, and every modifier keeps it plural, state methods included.
    assertType($counted, PupFactory::new()->count(3));
    assertType($counted, PupFactory::new()->white()->count(3));
    assertType($counted, PupFactory::new()->count(3)->white());
    assertType($counted, PupFactory::new()->count(3)->state(['coat' => 'black'])->states('white')->sequence(['coat' => 'white']));
    assertType($counted, PupFactory::new()->count(3)->for($pack)->for('pack')->recycle($pack)->has('collar')->hasAttached('pupFoods', 2));
    assertType($counted, PupFactory::new()->count(3)->afterMaking(fn() => null)->afterCreating(fn() => null)->count(5));

    // Its make() and create() always return a collection.
    assertType($collection, PupFactory::new()->count(3)->make());
    assertType($collection, PupFactory::new()->count(3)->white()->create());
    assertType('list<array<string, mixed>>', PupFactory::new()->count(3)->raw());
    assertType(PupFactory::class, PupFactory::new()->count(3)->getFactory());
}
