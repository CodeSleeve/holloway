<?php

namespace CodeSleeve\Holloway\Tests\Integration;

use LogicException;
use InvalidArgumentException;
use Illuminate\Database\Capsule\Manager as Capsule;
use CodeSleeve\Holloway\Holloway;
use CodeSleeve\Holloway\Exceptions\UknownRelationshipException;
use CodeSleeve\Holloway\Tests\Fixtures\Entities\{Collar, Pack, Pup, PupFood};
use CodeSleeve\Holloway\Tests\Fixtures\Factories\{CollarFactory, PackFactory, PupFactory};
use CodeSleeve\Holloway\Tests\Fixtures\Mappers\PackMapper;
use CodeSleeve\Holloway\Tests\Helpers\CanBuildTestFixtures;

/**
 * for(), has() and hasAttached() given the name of a relationship: the factory comes from the related entity's mapper.
 */
class EntityFactoryRelationshipNamesTest extends TestCase
{
    use CanBuildTestFixtures;

    /**
     * @return  void
     */
    public static function setUpBeforeClass(): void
    {
        Holloway::instance()->register([
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\CollarWithFactoryMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\CompanyWithFactoryMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\PackWithFactoryMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\PupFoodWithFactoryMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\PupWithFactoryMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\UserMapper',
        ]);
    }

    /** @test */
    public function has_creates_children_with_the_factory_of_the_related_mapper()
    {
        // given
        $this->buildFixtures();

        // when
        $one = PackFactory::new()->has('pups')->create();
        $three = PackFactory::new()->has('pups', 3)->create();

        // then
        $this->assertCount(1, $one->pups);
        $this->assertCount(3, $three->pups);
        $this->assertContainsOnlyInstancesOf(Pup::class, $three->pups);
        $this->assertSame(3, Capsule::table('pups')->where('pack_id', $three->id)->count());
    }

    /** @test */
    public function has_applies_a_state_given_as_an_array_or_a_closure()
    {
        // given
        $this->buildFixtures();

        // when
        $white = PackFactory::new()->has('pups', 2, ['coat' => 'white'])->create();
        $named = PackFactory::new()->has('pups', 1, fn(array $attributes) => ['last_name' => "{$attributes['coat']} pup"])->create();
        $collared = PupFactory::new()->has('collar', null, ['color' => 'green'])->create();

        // then
        $this->assertSame(['white', 'white'], Capsule::table('pups')->where('pack_id', $white->id)->pluck('coat')->all());
        $this->assertSame('brindle pup', $named->pups->first()->last_name);
        $this->assertInstanceOf(Collar::class, $collared->collar);
        $this->assertSame('green', Capsule::table('collars')->where('pup_id', $collared->id)->value('color'));
    }

    /** @test */
    public function for_creates_the_parent_with_the_factory_of_the_related_mapper()
    {
        // given
        $this->buildFixtures();

        // when
        $pups = PupFactory::new()->count(2)->for('pack', ['name' => 'Wolves'])->create();
        $closure = PupFactory::new()->for('pack', fn() => ['name' => 'Closure Pack'])->create();
        $collar = CollarFactory::new()->for('pup')->create();

        // then
        $this->assertSame('Wolves', $pups[0]->pack->name);
        $this->assertSame($pups[0]->pack, $pups[1]->pack);
        $this->assertSame([$pups[0]->pack->id, $pups[0]->pack->id], $pups->map(fn(Pup $pup) => $pup->pack_id)->all());
        $this->assertSame('Closure Pack', Capsule::table('packs')->where('id', $closure->pack_id)->value('name'));
        $this->assertSame($collar->pup->id, $collar->pup_id);
    }

    /** @test */
    public function has_attached_creates_related_entities_with_pivot_rows()
    {
        // given
        $this->buildFixtures();

        // when
        $pup = PupFactory::new()->hasAttached('pupFoods', 2, [], ['name' => 'Kibble'])->create();

        // then
        $this->assertCount(2, $pup->pupFoods);
        $this->assertContainsOnlyInstancesOf(PupFood::class, $pup->pupFoods);
        $this->assertSame(['Kibble', 'Kibble'], $pup->pupFoods->map(fn(PupFood $food) => $food->name)->all());
        $this->assertSame(2, Capsule::table('pups_pup_foods')->where('pup_id', $pup->id)->count());
    }

    /** @test */
    public function it_throws_when_the_related_mapper_declares_no_factory()
    {
        // given
        $mappers = Holloway::instance()->getMappers();
        $packMapper = new PackMapper;
        $packMapper->defineRelations();
        Holloway::instance()->setMappers([Pack::class => $packMapper] + $mappers);

        try {
            // when
            PupFactory::new()->for('pack');
            $this->fail('Expected a LogicException.');
        } catch (LogicException $exception) {
            // then
            $this->assertStringContainsString('[' . Pack::class . ']', $exception->getMessage());
            $this->assertStringContainsString('Set the $factory property of ' . PackMapper::class, $exception->getMessage());
        } finally {
            Holloway::instance()->setMappers($mappers);
        }
    }

    /** @test */
    public function it_throws_for_an_unknown_relationship_name_or_one_of_the_wrong_kind()
    {
        $this->assertThrows(fn() => PackFactory::new()->has('wolves'), UknownRelationshipException::class, "PackFactory::has(): the [wolves] relationship hasn't been defined");
        $this->assertThrows(fn() => PupFactory::new()->has('pack'), InvalidArgumentException::class, 'is a BelongsTo relationship to [' . Pack::class . ']; has() needs a HasOne or HasMany relationship.');
        $this->assertThrows(fn() => PupFactory::new()->for('pupFoods'), InvalidArgumentException::class, 'for() needs a BelongsTo relationship.');
        $this->assertThrows(fn() => PupFactory::new()->hasAttached('collar'), InvalidArgumentException::class, 'hasAttached() needs a BelongsToMany relationship.');
    }

    /** @test */
    public function it_throws_when_the_arguments_of_the_two_forms_are_mixed()
    {
        $this->assertThrows(fn() => PackFactory::new()->has(PupFactory::new(), 3), InvalidArgumentException::class, 'a count and a state can only be given with a relationship name');
        $this->assertThrows(fn() => PackFactory::new()->has('pups', 'pups'), InvalidArgumentException::class, 'the second argument is the number of children');
        $this->assertThrows(fn() => PupFactory::new()->for(new Pack('Pack'), ['name' => 'x']), InvalidArgumentException::class, 'a state can only be given with a relationship name');
        $this->assertThrows(fn() => PupFactory::new()->hasAttached('pupFoods', ['pinned' => true]), InvalidArgumentException::class, 'with a relationship name, the arguments are the count');
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    private function assertThrows(callable $callback, string $exception, string $message) : void
    {
        try {
            $callback();
        } catch (\Throwable $thrown) {
            $this->assertInstanceOf($exception, $thrown);
            $this->assertStringContainsString($message, $thrown->getMessage());

            return;
        }

        $this->fail("Expected a $exception to be thrown.");
    }
}
