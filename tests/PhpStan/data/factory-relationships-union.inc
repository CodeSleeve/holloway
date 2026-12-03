<?php

namespace CodeSleeve\Holloway\Tests\PhpStan\Data\FactoryRelationshipsUnion;

use CodeSleeve\Holloway\Tests\Fixtures\Factories\PupFactory;

function twoMappersNameOneFactory() : void
{
    // PupWithFactoryMapper and PupWithOwnerMapper both name PupFactory: a name either declares is accepted.
    PupFactory::new()->for('owner');
    PupFactory::new()->for('pack');

    PupFactory::new()->for('ownr');
}
