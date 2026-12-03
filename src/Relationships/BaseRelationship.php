<?php

namespace CodeSleeve\Holloway\Relationships;

use Illuminate\Support\Collection;
use Closure;
use stdClass;

abstract class BaseRelationship implements Relationship
{
    protected string $name;
    protected string $table;
    protected string $foreignKeyName;
    protected string $localKeyName;
    protected string $entityName;
    protected Closure $query;
    protected ?Collection $data = null;

    public function __construct(string $name, string $table, string $foreignKeyName, string $localKeyName, string $entityName, Closure $query)
    {
        $this->name = $name;
        $this->table = $table;
        $this->foreignKeyName = $foreignKeyName;
        $this->localKeyName = $localKeyName;
        $this->entityName = $entityName;
        $this->query = $query;
    }

    /**
     * Fetch and store the related records for this relationship.
     */
    abstract public function load(Collection $records, ?Closure $constraints = null) : void;

    /**
     * Generate the related entities for a given record.
     *
     * @param  stdClass $record
     * @return mixed
     */
    abstract public function for(stdClass $record);

    /**
     * Return the entity class name for this relationship.
     *
     * @return string
     */
    public function getEntityName() : string
    {
        return $this->entityName;
    }

    /**
     * Return the raw stdClass related records that have been loaded onto this relationship
     *
     * @return Collection|null
     */
    public function getData() : ?Collection
    {
        return $this->data;
    }

    /**
     * @return string
     */
    public function getName() : string
    {
        return $this->name;
    }

    /**
     * Return the table of the related entities.
     */
    public function getTable() : string
    {
        return $this->table;
    }

    /**
     * Return the name of the foreign key column. For a belongsTo relationship it's the column on this
     * mapper's table; for a hasOne or hasMany it's the column on the related table; for a belongsToMany
     * it's the key column of the related table.
     */
    public function getForeignKeyName() : string
    {
        return $this->foreignKeyName;
    }

    /**
     * Return the name of the local key column. For a belongsTo relationship it's the key column on the
     * related (owning) table; for a hasOne, hasMany or belongsToMany it's the key column of this mapper's table.
     */
    public function getLocalKeyName() : string
    {
        return $this->localKeyName;
    }
}