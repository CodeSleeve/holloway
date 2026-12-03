<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Mappers;

use Closure;
use stdClass;
use Illuminate\Support\Collection;
use CodeSleeve\Holloway\Tests\Fixtures\Entities\PlainPack;

/**
 * Maps PlainPack entities (which have no mapperFill() method) onto the packs table.
 */
class PlainPackMapper extends Mapper
{
    protected string $table = 'packs';
    protected string $entityClassName = PlainPack::class;
    protected bool $hasTimestamps = false;

    public function getIdentifier($entity)
    {
        return $entity->id();
    }

    public function setIdentifier($entity, $value) : void
    {
        $this->set($entity, ['id' => $value]);
    }

    public function hydrate(stdClass $record, Collection $relations)
    {
        $entity = $this->instantiateEntity((array) $record);

        $this->set($entity, ['id' => $record->id, 'name' => $record->name]);

        return $entity;
    }

    public function dehydrate($entity) : array
    {
        return array_filter(['id' => $entity->id(), 'name' => $entity->name()], fn($value) => $value !== null);
    }

    public function factoryFill($entity, array $attributes)
    {
        $this->set($entity, ['name' => $attributes['name']]);

        return $entity;
    }

    /**
     * @param array<string, mixed> $properties
     */
    private function set(PlainPack $entity, array $properties) : void
    {
        Closure::bind(function (array $properties) {
            foreach ($properties as $name => $value) {
                $this->$name = $value;
            }
        }, $entity, PlainPack::class)($properties);
    }
}
