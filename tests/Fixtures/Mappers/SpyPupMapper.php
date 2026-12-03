<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

/**
 * A pup mapper that records what the factories pass to factoryInsert() and factoryFillRelation().
 */
class SpyPupMapper extends PupMapper
{
    /**
     * @var array<int, mixed>
     */
    public array $factoryInserts = [];

    /**
     * @var list<array{string, mixed}>
     */
    public array $factoryFillRelations = [];

    public function factoryFillRelation($entity, string $relationship, $related)
    {
        $this->factoryFillRelations[] = [$relationship, $related];

        return parent::factoryFillRelation($entity, $relationship, $related);
    }

    public function factoryInsert($entity) : bool
    {
        $this->factoryInserts[] = $entity;

        return parent::factoryInsert($entity);
    }
}
