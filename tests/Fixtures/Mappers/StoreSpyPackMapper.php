<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

/**
 * A pack mapper that records the collections it stores, without overriding factoryInsert() or store().
 */
class StoreSpyPackMapper extends PackMapper
{
    /**
     * @var list<iterable<mixed>>
     */
    public array $storedCollections = [];

    protected function storeEntities(iterable $entities) : bool
    {
        $this->storedCollections[] = $entities;

        return parent::storeEntities($entities);
    }
}
