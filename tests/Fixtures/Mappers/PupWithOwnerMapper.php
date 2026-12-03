<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

use CodeSleeve\Holloway\Tests\Fixtures\Entities\User;
use CodeSleeve\Holloway\Tests\Fixtures\Factories\PupFactory;

/**
 * A second pup mapper that names PupFactory and adds a relationship to PupMapper's (for the PHPStan rule tests).
 */
class PupWithOwnerMapper extends PupMapper
{
    protected ?string $factory = PupFactory::class;

    public function defineRelations() : void
    {
        parent::defineRelations();

        $this->belongsTo('owner', User::class, 'owner_id');
    }
}
