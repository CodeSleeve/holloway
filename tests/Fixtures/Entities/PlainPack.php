<?php

namespace CodeSleeve\Holloway\Tests\Fixtures\Entities;

/**
 * An entity that doesn't extend the fixture Entity base class, so it has no mapperFill() method.
 * Its mapper fills it through factoryFill() instead (see PlainPackMapper).
 */
final class PlainPack
{
    private ?int $id = null;
    private string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }

    public function id() : ?int
    {
        return $this->id;
    }

    public function name() : string
    {
        return $this->name;
    }
}
