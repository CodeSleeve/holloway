<?php

namespace CodeSleeve\Holloway\Tests\PhpStan\Data\Factories;

use CodeSleeve\Holloway\Tests\Fixtures\Entities\Pup;
use CodeSleeve\Holloway\Tests\Fixtures\Factories\PupFactory;

use function PHPStan\Testing\assertType;

function factories() : void
{
    // Modifiers keep the concrete factory class, so state methods stay callable.
    assertType(PupFactory::class, PupFactory::new());
    assertType(PupFactory::class, PupFactory::new()->white()->count(2)->state(['coat' => 'black']));

    // Building returns the entity of the factory (or a collection of them when a count is set).
    assertType(Pup::class . '|Illuminate\Support\Collection<int, ' . Pup::class . '>', PupFactory::new()->make());
    assertType(Pup::class . '|Illuminate\Support\Collection<int, ' . Pup::class . '>', PupFactory::new()->create());
    assertType('class-string<' . Pup::class . '>', PupFactory::new()->getEntityClassName());
}
