<?php

namespace CodeSleeve\Holloway\Tests\PhpStan\Data\FactoryRelationships;

use CodeSleeve\Holloway\Tests\Fixtures\Entities\Pack;
use CodeSleeve\Holloway\Tests\Fixtures\Factories\{DynamicCollarFactory, PackFactory, PupFactory, StrayPupFactory};

function relationshipNames(string $dynamic, Pack $pack) : void
{
    // Names the mappers declare (PackWithFactoryMapper and PupWithFactoryMapper name these factories).
    PackFactory::new()->has('pups', 3);
    PackFactory::new()->has('collars');
    PupFactory::new()->for('pack')->has('collar')->hasAttached('pupFoods', 2);
    PackFactory::new()->count(2)->has('pups');

    // Typos.
    PackFactory::new()->has('pupz', 3);
    PackFactory::new()->count(2)->has('pupz');
    PupFactory::new()->for('pakc', ['name' => 'Wolves']);
    PupFactory::new()->hasAttached('pupFood');

    // Not checked: a name that isn't known statically, the object and factory forms, a factory that no mapper names,
    // and a factory whose mapper's relationship names aren't all literal (DynamicCollarMapper).
    PackFactory::new()->has($dynamic);
    PupFactory::new()->for($pack);
    PackFactory::new()->has(PupFactory::new(), 'pupz');
    StrayPupFactory::new()->for('nope');
    DynamicCollarFactory::new()->for('nope');
}
