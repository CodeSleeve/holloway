<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

use CodeSleeve\Holloway\Tests\Fixtures\Entities\Pup;
use CodeSleeve\Holloway\Tests\Fixtures\Factories\DynamicCollarFactory;

/**
 * A mapper whose relationship names aren't all literal (for the PHPStan rule tests), so the relationship names given
 * to its factory can't be checked.
 */
class DynamicCollarMapper extends CollarMapper
{
    protected ?string $factory = DynamicCollarFactory::class;

    public function defineRelations() : void
    {
        $name = PHP_VERSION_ID > 0 ? 'pup' : 'owner';

        $this->belongsTo($name, Pup::class);
    }
}
