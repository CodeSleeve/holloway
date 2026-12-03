<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

use CodeSleeve\Holloway\Tests\Fixtures\Entities\{Company, Pup};

/**
 * A pup food mapper whose belongs-to-many relationship to pups uses the same pivot table as the pup mapper's, so each
 * side is the inverse of the other.
 */
class PupFoodWithPupsMapper extends PupFoodMapper
{
    public function defineRelations() : void
    {
        $this->belongsTo('company', Company::class);
        $this->belongsToMany('pups', Pup::class, 'pups_pup_foods', 'pup_food_id', 'pup_id');
    }
}
