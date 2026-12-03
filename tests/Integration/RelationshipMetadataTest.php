<?php

namespace CodeSleeve\Holloway\Tests\Integration;

use CodeSleeve\Holloway\Holloway;
use CodeSleeve\Holloway\Relationships\{BelongsTo, BelongsToMany, HasMany, HasOne};
use CodeSleeve\Holloway\Tests\Fixtures\Entities\{Pack, Pup, PupFood};

class RelationshipMetadataTest extends TestCase
{
    /**
     * @return  void
     */
    public static function setUpBeforeClass(): void
    {
        Holloway::instance()->register([
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\CollarMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\CompanyMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\PackMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\PupFoodMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\PupMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\UserMapper',
        ]);
    }

    /** @test */
    public function a_belongs_to_relationship_exposes_its_table_and_keys()
    {
        // when
        $relationship = Holloway::instance()->getMapper(Pup::class)->getRelationship('pack');

        // then
        $this->assertInstanceOf(BelongsTo::class, $relationship);
        $this->assertSame('packs', $relationship->getTable());
        $this->assertSame('pack_id', $relationship->getForeignKeyName());
        $this->assertSame('id', $relationship->getLocalKeyName());
    }

    /** @test */
    public function has_one_and_has_many_relationships_expose_their_table_and_keys()
    {
        // when
        $collar = Holloway::instance()->getMapper(Pup::class)->getRelationship('collar');
        $pups = Holloway::instance()->getMapper(Pack::class)->getRelationship('pups');

        // then
        $this->assertInstanceOf(HasOne::class, $collar);
        $this->assertSame(['collars', 'pup_id', 'id'], [$collar->getTable(), $collar->getForeignKeyName(), $collar->getLocalKeyName()]);
        $this->assertInstanceOf(HasMany::class, $pups);
        $this->assertSame(['pups', 'pack_id', 'id'], [$pups->getTable(), $pups->getForeignKeyName(), $pups->getLocalKeyName()]);
    }

    /** @test */
    public function relationships_with_default_keys_expose_the_keys_that_were_derived()
    {
        // when
        $company = Holloway::instance()->getMapper(PupFood::class)->getRelationship('company');
        $pupFoods = Holloway::instance()->getMapper(Pup::class)->getRelationship('pupFoods');

        // then
        $this->assertSame(['companies', 'company_id', 'id'], [$company->getTable(), $company->getForeignKeyName(), $company->getLocalKeyName()]);
        $this->assertInstanceOf(BelongsToMany::class, $pupFoods);
        $this->assertSame(['pup_foods', 'id', 'id'], [$pupFoods->getTable(), $pupFoods->getForeignKeyName(), $pupFoods->getLocalKeyName()]);
        $this->assertSame(['pups_pup_foods', 'pup_id', 'pup_food_id'], [$pupFoods->getPivotTable(), $pupFoods->getPivotLocalKeyName(), $pupFoods->getPivotForeignKeyName()]);
    }
}
