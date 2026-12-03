<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

/**
 * A pup mapper that records what the factories pass to factoryInsert().
 */
class SpyPupMapper extends PupMapper
{
    /**
     * @var array<int, mixed>
     */
    public array $factoryInserts = [];

    public function factoryInsert($entity) : bool
    {
        $this->factoryInserts[] = $entity;

        return parent::factoryInsert($entity);
    }
}
