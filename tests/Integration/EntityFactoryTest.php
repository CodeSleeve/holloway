<?php

namespace CodeSleeve\Holloway\Tests\Integration;

use BadMethodCallException;
use InvalidArgumentException;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Support\Collection;
use CodeSleeve\Holloway\Holloway;
use CodeSleeve\Holloway\Factories\CountedFactory;
use CodeSleeve\Holloway\Exceptions\UknownRelationshipException;
use CodeSleeve\Holloway\Tests\Fixtures\Entities\{Collar, Company, Pack, Pup, PupFood};
use CodeSleeve\Holloway\Tests\Fixtures\Factories\{CollarFactory, PackFactory, PupFactory, PupFoodFactory};
use CodeSleeve\Holloway\Tests\Fixtures\Mappers\{PackMapper, PupFoodWithPupsMapper, SpyPupMapper, StoreSpyPackMapper};
use CodeSleeve\Holloway\Tests\Helpers\CanBuildTestFixtures;

class EntityFactoryTest extends TestCase
{
    use CanBuildTestFixtures;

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

    /**
     * @return array<string, int>
     */
    private function rowCounts() : array
    {
        return collect(['packs', 'pups', 'collars', 'companies', 'pup_foods', 'pups_pup_foods'])
            ->mapWithKeys(fn($table) => [$table => Capsule::table($table)->count()])
            ->all();
    }

    /**
     * Return how many rows each table gained since the given counts were taken (tables that gained none are left out).
     *
     * @param  array<string, int>  $before
     * @return array<string, int>
     */
    private function newRows(array $before) : array
    {
        $after = $this->rowCounts();

        return array_filter(array_map(fn($count) => $count, array_combine(
            array_keys($before),
            array_map(fn($table) => $after[$table] - $before[$table], array_keys($before))
        )));
    }

    /**
     * A pack that has a key (but no row), to recycle into pups that are only made.
     */
    private function packWithKey() : Pack
    {
        $pack = new Pack('Recycled');
        $pack->setId(42);

        return $pack;
    }

    /**
     * Run the callback and return the queries it ran on the default connection.
     *
     * @return list<array<string, mixed>>
     */
    private function queriesOf(callable $callback) : array
    {
        $connection = Capsule::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        try {
            $callback();
        } finally {
            $connection->disableQueryLog();
        }

        return $connection->getQueryLog();
    }

    /** @test */
    public function it_makes_an_entity_and_its_parent_without_storing_them()
    {
        // given
        $this->buildFixtures();
        $before = $this->rowCounts();

        // when
        $pup = PupFactory::new()->make(['first_name' => 'Made']);

        // then
        $this->assertInstanceOf(Pup::class, $pup);
        $this->assertNull($pup->id);
        $this->assertSame('Made', $pup->first_name);
        $this->assertInstanceOf(Pack::class, $pup->pack);
        $this->assertNull($pup->pack->id);
        $this->assertArrayNotHasKey('pack_id', $pup->toArray());
        $this->assertSame([], $this->newRows($before));
    }

    /** @test */
    public function it_makes_a_whole_object_graph_without_a_single_query()
    {
        // given
        $factory = PackFactory::new()->has(
            PupFactory::new()->count(2)->has(CollarFactory::new(), 'collar')->hasAttached(PupFoodFactory::new()->count(2))
        );
        $pack = null;
        $collar = null;

        // when
        $queries = $this->queriesOf(function () use ($factory, &$pack, &$collar) {
            $pack = $factory->make();
            $collar = CollarFactory::new()->for(PupFactory::new()->for(PackFactory::new()))->make();
        });

        // then
        $this->assertSame([], $queries);

        $this->assertNull($pack->id);
        $this->assertCount(2, $pack->pups);

        foreach ($pack->pups as $pup) {
            $this->assertSame($pack, $pup->pack);
            $this->assertArrayNotHasKey('pack_id', $pup->toArray());
            $this->assertInstanceOf(Collar::class, $pup->collar);
            $this->assertSame($pup, $pup->collar->pup);
            $this->assertInstanceOf(Company::class, $pup->collar->company);
            $this->assertCount(2, $pup->pupFoods);
            $this->assertInstanceOf(Company::class, $pup->pupFoods[0]->company);
            $this->assertArrayNotHasKey('company_id', $pup->pupFoods[0]->toArray());
        }

        $this->assertInstanceOf(Pack::class, $collar->pup->pack);
        $this->assertNull($collar->pup->pack->id);
    }

    /** @test */
    public function it_sets_the_foreign_key_when_making_with_a_parent_that_has_a_key()
    {
        // given
        $pack = $this->packWithKey();

        // when
        $queries = $this->queriesOf(function () use ($pack, &$given, &$recycled, &$children) {
            $given = PupFactory::new()->for($pack)->make();
            $recycled = CollarFactory::new()->recycle($pack)->make();
            $children = PackFactory::new()->has(PupFactory::new()->count(2))->make(['id' => 7]);
        });

        // then
        $this->assertSame([], $queries);
        $this->assertSame([$pack, 42], [$given->pack, $given->pack_id]);
        $this->assertSame([$pack, 42], [$recycled->pup->pack, $recycled->pup->pack_id]);
        $this->assertSame([7, 7], $children->pups->map(fn(Pup $pup) => $pup->pack_id)->all());
    }

    /** @test */
    public function it_does_not_set_a_relationship_that_has_was_not_called_for()
    {
        // when
        $pack = PackFactory::new()->make();
        $pup = PupFactory::new()->make();

        // then
        $this->assertArrayNotHasKey('pups', $pack->toArray());
        $this->assertArrayNotHasKey('collar', $pup->toArray());
        $this->assertArrayNotHasKey('pups', $pup->pack->toArray());
    }

    /** @test */
    public function it_sets_relationships_through_the_mappers_factory_fill_relation_when_making_and_creating()
    {
        // given
        $this->buildFixtures();
        $mappers = Holloway::instance()->getMappers();
        $spy = new SpyPupMapper;
        $spy->defineRelations();
        Holloway::instance()->setMappers([Pup::class => $spy] + $mappers);
        $factory = PupFactory::new()->has(CollarFactory::new(), 'collar')->hasAttached(PupFoodFactory::new()->count(2));

        try {
            // when
            $made = $factory->make();
            $madeCalls = $spy->factoryFillRelations;
            $spy->factoryFillRelations = [];
            $created = $factory->create();
            $createdCalls = $spy->factoryFillRelations;
        } finally {
            Holloway::instance()->setMappers($mappers);
        }

        // then
        foreach ([[$made, $madeCalls], [$created, $createdCalls]] as [$pup, $calls]) {
            // The collar's own pup is filled by the collar's mapper, so the pup mapper sees only the pup's relations.
            $this->assertSame(['pack', 'collar', 'pupFoods'], array_column($calls, 0));
            $this->assertSame([$pup->pack, $pup->collar], [$calls[0][1], $calls[1][1]]);
            $this->assertEquals($pup->pupFoods, $calls[2][1]);
        }
    }

    /** @test */
    public function it_fills_the_inverse_of_a_belongs_to_many_relationship()
    {
        // given
        $this->buildFixtures();
        $mappers = Holloway::instance()->getMappers();
        $pupFoods = new PupFoodWithPupsMapper;
        Holloway::instance()->setMappers([PupFood::class => $pupFoods] + $mappers);
        $pupFoods->defineRelations();

        try {
            // when
            $made = PupFactory::new()->hasAttached(PupFoodFactory::new()->count(2))->make();
            $created = PupFactory::new()->hasAttached(PupFoodFactory::new())->create();
        } finally {
            Holloway::instance()->setMappers($mappers);
        }

        // then
        $this->assertSame([[$made], [$made]], $made->pupFoods->map(fn(PupFood $food) => $food->pups->all())->all());
        $this->assertSame([$created], $created->pupFoods[0]->pups->all());
    }

    /** @test */
    public function it_stores_the_entities_it_creates_and_returns_a_collection_when_given_a_count()
    {
        // given
        $this->buildFixtures();
        $before = $this->rowCounts();

        // when
        $pup = PupFactory::new()->create();
        $pups = PupFactory::new()->count(2)->create();
        $none = PupFactory::new()->count(0)->create();

        // then
        $this->assertNotNull($pup->id);
        $this->assertSame($pup->pack_id, Capsule::table('pups')->where('id', $pup->id)->value('pack_id'));
        $this->assertInstanceOf(Collection::class, $pups);
        $this->assertCount(2, $pups->filter(fn(Pup $pup) => $pup->id !== null));
        $this->assertInstanceOf(Collection::class, $none);
        $this->assertCount(0, $none);
        $this->assertSame(['packs' => 3, 'pups' => 3], $this->newRows($before));
    }

    /** @test */
    public function a_counted_factory_keeps_its_count_through_every_modifier_and_state_method()
    {
        // given
        $this->buildFixtures();
        $pack = Holloway::instance()->getMapper(Pack::class)->find(1);
        $made = [];

        // when
        $counted = PupFactory::new()->count(2)
            ->white()
            ->state(['first_name' => 'Counted'])
            ->states('white')
            ->sequence(['last_name' => 'A'], ['last_name' => 'B'])
            ->for($pack)
            ->has(CollarFactory::new(), 'collar')
            ->hasAttached(PupFoodFactory::new())
            ->recycle($pack)
            ->afterMaking(function (Pup $pup) use (&$made) { $made[] = $pup; })
            ->afterCreating(fn() => null);
        $pups = $counted->create();
        $three = $counted->count(3)->make();

        // then
        $this->assertInstanceOf(CountedFactory::class, $counted);
        $this->assertSame(2, $counted->getCount());
        $this->assertInstanceOf(PupFactory::class, $counted->getFactory());
        $this->assertInstanceOf(Collection::class, $pups);
        $this->assertSame([['Counted', 'A', 'white', 1], ['Counted', 'B', 'white', 1]], $pups->map(fn(Pup $pup) => [$pup->first_name, $pup->last_name, $pup->coat, $pup->pack_id])->all());
        $this->assertContainsOnlyInstancesOf(Collar::class, $pups->map(fn(Pup $pup) => $pup->collar));
        $this->assertCount(3, $three);
        $this->assertCount(5, $made);
    }

    /** @test */
    public function make_returns_one_entity_and_a_count_of_one_or_none_returns_a_collection()
    {
        // given
        $factory = PupFactory::new()->recycle($this->packWithKey());

        // then
        $this->assertInstanceOf(Pup::class, $factory->make());
        $this->assertInstanceOf(Collection::class, $factory->count(1)->make());
        $this->assertCount(1, $factory->count(1)->make());
        $this->assertCount(0, $factory->count(0)->make());
        $this->assertCount(2, $factory->count(2)->raw());
        $this->assertSame('brindle', $factory->raw()['coat']);
        $this->assertFalse(method_exists($factory, 'times'));
    }

    /** @test */
    public function a_counted_factory_only_forwards_the_state_methods_of_its_factory()
    {
        $this->assertThrows(fn() => PupFactory::new()->count(2)->unknown(), BadMethodCallException::class, 'is not a public method of ' . PupFactory::class);
        $this->assertThrows(fn() => PupFactory::new()->count(2)->definition(), BadMethodCallException::class, "doesn't return a factory");
        $this->assertThrows(fn() => PupFactory::new()->count(2)->faker(), BadMethodCallException::class, 'is not a public method of ' . PupFactory::class);
    }

    /** @test */
    public function a_parent_or_a_nested_factory_cannot_have_a_count()
    {
        $this->assertThrows(fn() => PupFactory::new()->make(['pack' => PackFactory::new()->count(2)]), InvalidArgumentException::class, 'the factory for [pack] has a count');
        $this->assertThrows(
            fn() => PupFactory::new()->for((new \CodeSleeve\Holloway\Factory(\Faker\Factory::create(), Holloway::instance()))->define(Pack::class, fn() => ['name' => 'Legacy'])->of(Pack::class)->times(2)),
            InvalidArgumentException::class,
            'the parent factory has a count'
        );
    }

    /** @test */
    public function it_creates_the_nested_relations_of_its_definition()
    {
        // given
        $this->buildFixtures();
        $before = $this->rowCounts();

        // when
        $collar = CollarFactory::new()->create();

        // then
        $this->assertInstanceOf(Pup::class, $collar->pup);
        $this->assertInstanceOf(Pack::class, $collar->pup->pack);
        $this->assertInstanceOf(Company::class, $collar->company);
        $this->assertSame($collar->pup->id, $collar->pup_id);
        $this->assertSame($collar->company->id, $collar->company_id);
        $this->assertSame($collar->pup->pack->id, $collar->pup->pack_id);
        $this->assertEquals(
            ['pup_id' => $collar->pup->id, 'company_id' => $collar->company->id],
            (array) Capsule::table('collars')->where('id', $collar->id)->first(['pup_id', 'company_id'])
        );
        $this->assertSame(['packs' => 1, 'pups' => 1, 'collars' => 1, 'companies' => 1], $this->newRows($before));
    }

    /** @test */
    public function a_nested_factory_under_a_column_name_gives_the_key_of_the_entity_it_creates()
    {
        // given
        $this->buildFixtures();
        $before = $this->rowCounts();

        // when
        $pupFood = PupFoodFactory::new()->create();

        // then
        $this->assertIsInt($pupFood->company_id);
        $this->assertTrue(Capsule::table('companies')->where('id', $pupFood->company_id)->exists());
        $this->assertSame(['companies' => 1, 'pup_foods' => 1], $this->newRows($before));
    }

    /** @test */
    public function it_uses_an_existing_parent_given_with_for_and_sets_its_key_and_relation()
    {
        // given
        $this->buildFixtures();
        $pack = Holloway::instance()->getMapper(Pack::class)->find(1);
        $before = $this->rowCounts();

        // when
        $pups = PupFactory::new()->count(3)->for($pack)->create();

        // then
        $this->assertSame([1, 1, 1], $pups->map(fn(Pup $pup) => $pup->pack_id)->all());
        $this->assertSame([$pack, $pack, $pack], $pups->map(fn(Pup $pup) => $pup->pack)->all());
        $this->assertSame(3, Capsule::table('pups')->whereIn('id', $pups->pluck('id'))->where('pack_id', 1)->count());
        $this->assertSame(['pups' => 3], $this->newRows($before));
    }

    /** @test */
    public function it_creates_one_parent_from_a_factory_given_with_for_and_shares_it()
    {
        // given
        $this->buildFixtures();
        $before = $this->rowCounts();

        // when
        $pups = PupFactory::new()->count(2)->for(PackFactory::new()->state(['name' => 'Wolves']), 'pack')->create();

        // then
        $this->assertSame('Wolves', $pups[0]->pack->name);
        $this->assertSame($pups[0]->pack, $pups[1]->pack);
        $this->assertSame([$pups[0]->pack->id, $pups[0]->pack->id], $pups->map(fn(Pup $pup) => $pup->pack_id)->all());
        $this->assertSame(['packs' => 1, 'pups' => 2], $this->newRows($before));
    }

    /** @test */
    public function it_does_not_build_a_nested_parent_when_the_caller_or_a_state_gives_its_key()
    {
        // given
        $this->buildFixtures();
        $before = $this->rowCounts();

        // when
        $pup = PupFactory::new()->create(['pack_id' => 2]);
        $stated = PupFactory::new()->state(['pack_id' => 1])->create();

        // then
        $this->assertSame(2, $pup->pack_id);
        $this->assertSame(2, Capsule::table('pups')->where('id', $pup->id)->value('pack_id'));
        $this->assertSame(1, $stated->pack_id);
        $this->assertSame(['pups' => 2], $this->newRows($before));
    }

    /** @test */
    public function it_sets_the_key_of_a_parent_entity_that_the_caller_gives_as_the_relation()
    {
        // given
        $this->buildFixtures();
        $pack = Holloway::instance()->getMapper(Pack::class)->find(2);
        $before = $this->rowCounts();

        // when
        $pup = PupFactory::new()->create(['pack' => $pack]);

        // then
        $this->assertSame($pack, $pup->pack);
        $this->assertSame(2, $pup->pack_id);
        $this->assertSame(['pups' => 1], $this->newRows($before));
    }

    /** @test */
    public function it_recycles_existing_entities_instead_of_creating_new_ones_all_the_way_down()
    {
        // given
        $this->buildFixtures();
        $pack = Holloway::instance()->getMapper(Pack::class)->find(1);
        $before = $this->rowCounts();

        // when
        $pups = PupFactory::new()->count(5)->recycle($pack)->create();
        $collar = CollarFactory::new()->recycle(new Collection([$pack]))->create();

        // then
        $this->assertSame(array_fill(0, 5, $pack), $pups->map(fn(Pup $pup) => $pup->pack)->all());
        $this->assertSame(array_fill(0, 5, 1), $pups->map(fn(Pup $pup) => $pup->pack_id)->all());
        $this->assertSame($pack, $collar->pup->pack);
        $this->assertSame(['pups' => 6, 'collars' => 1, 'companies' => 1], $this->newRows($before));
    }

    /** @test */
    public function it_creates_has_many_children_with_the_parents_key_and_fills_the_relation()
    {
        // given
        $this->buildFixtures();
        $before = $this->rowCounts();

        // when
        $pack = PackFactory::new()->has(PupFactory::new()->count(2)->white())->create();

        // then
        $this->assertInstanceOf(Collection::class, $pack->pups);
        $this->assertCount(2, $pack->pups);
        $this->assertSame([$pack->id, $pack->id], $pack->pups->map(fn(Pup $pup) => $pup->pack_id)->all());
        $this->assertSame([$pack, $pack], $pack->pups->map(fn(Pup $pup) => $pup->pack)->all());
        $this->assertSame(['white', 'white'], Capsule::table('pups')->where('pack_id', $pack->id)->pluck('coat')->all());
        $this->assertSame(['packs' => 1, 'pups' => 2], $this->newRows($before));
    }

    /** @test */
    public function it_creates_a_has_one_child_and_fills_the_relation_with_it()
    {
        // given
        $this->buildFixtures();
        $before = $this->rowCounts();

        // when
        $pup = PupFactory::new()->has(CollarFactory::new()->state(['color' => 'green']), 'collar')->create();

        // then
        $this->assertInstanceOf(Collar::class, $pup->collar);
        $this->assertSame($pup->id, $pup->collar->pup_id);
        $this->assertSame('green', Capsule::table('collars')->where('pup_id', $pup->id)->value('color'));
        $this->assertSame(['packs' => 1, 'pups' => 1, 'collars' => 1, 'companies' => 1], $this->newRows($before));
    }

    /** @test */
    public function it_attaches_belongs_to_many_entities_with_pivot_rows()
    {
        // given
        $this->buildFixtures();
        $before = $this->rowCounts();

        // when
        $pups = PupFactory::new()->count(2)->hasAttached(PupFoodFactory::new()->count(3))->create();

        // then
        foreach ($pups as $pup) {
            $this->assertCount(3, $pup->pupFoods);
            $this->assertContainsOnlyInstancesOf(PupFood::class, $pup->pupFoods);
            $this->assertEquals(
                $pup->pupFoods->pluck('id')->sort()->values()->all(),
                Capsule::table('pups_pup_foods')->where('pup_id', $pup->id)->orderBy('pup_food_id')->pluck('pup_food_id')->all()
            );
        }

        $this->assertSame(['packs' => 2, 'pups' => 2, 'companies' => 6, 'pup_foods' => 6, 'pups_pup_foods' => 6], $this->newRows($before));
    }

    /** @test */
    public function it_makes_children_without_storing_them_when_it_only_makes()
    {
        // given
        $this->buildFixtures();
        $before = $this->rowCounts();

        // when
        $pack = PackFactory::new()->has(PupFactory::new()->count(2))->make();

        // then
        $this->assertNull($pack->id);
        $this->assertCount(2, $pack->pups);
        $this->assertSame([$pack, $pack], $pack->pups->map(fn(Pup $pup) => $pup->pack)->all());
        $this->assertSame([], $this->newRows($before));
    }

    /** @test */
    public function it_applies_states_in_order_including_closures_and_state_methods()
    {
        // when
        $pup = PupFactory::new()
            ->recycle($this->packWithKey())
            ->white()
            ->state(fn(array $attributes) => ['last_name' => "{$attributes['coat']} pup"])
            ->state(['first_name' => 'Stated'])
            ->make();
        $named = PupFactory::new()->recycle($this->packWithKey())->states('white')->make();

        // then
        $this->assertSame(['Stated', 'white pup', 'white'], [$pup->first_name, $pup->last_name, $pup->coat]);
        $this->assertSame('white', $named->coat);
    }

    /** @test */
    public function it_throws_for_a_state_that_is_not_a_state_method()
    {
        // then
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unable to locate [create] state for [' . Pup::class . ']');

        // when
        PupFactory::new()->state('create');
    }

    /** @test */
    public function it_applies_a_sequence_of_states_in_turn()
    {
        // given
        $factory = PupFactory::new()->recycle($this->packWithKey());

        // when
        $pups = $factory->count(4)->sequence(['coat' => 'black'], ['coat' => 'white'])->make();

        // then
        $this->assertSame(['black', 'white', 'black', 'white'], $pups->map(fn(Pup $pup) => $pup->coat)->all());
    }

    /** @test */
    public function it_passes_the_index_of_each_entity_to_a_sequence_closure()
    {
        // when
        $pups = PupFactory::new()
            ->recycle($this->packWithKey())
            ->count(3)
            ->sequence(fn(int $index, array $attributes) => ['first_name' => "Pup $index", 'last_name' => $attributes['coat']])
            ->make();

        // then
        $this->assertSame(['Pup 0', 'Pup 1', 'Pup 2'], $pups->map(fn(Pup $pup) => $pup->first_name)->all());
        $this->assertSame(['brindle', 'brindle', 'brindle'], $pups->map(fn(Pup $pup) => $pup->last_name)->all());
    }

    /** @test */
    public function it_returns_the_raw_attributes()
    {
        // given
        $pack = $this->packWithKey();

        // when
        $raw = PupFactory::new()->recycle($pack)->raw(['first_name' => 'Raw']);
        $many = PupFactory::new()->recycle($pack)->count(2)->raw();

        // then
        $this->assertSame(['pack' => $pack, 'first_name' => 'Raw', 'last_name' => 'Factory', 'coat' => 'brindle', 'pack_id' => 42], $raw);
        $this->assertCount(2, $many);
        $this->assertSame(42, $many[1]['pack_id']);
    }

    /** @test */
    public function it_does_not_call_a_closure_attribute_that_the_caller_overrides()
    {
        // given
        $calls = 0;
        $factory = PupFactory::new()->recycle($this->packWithKey())->state(['last_name' => function () use (&$calls) {
            $calls++;

            return 'Closure';
        }]);

        // when
        $closure = $factory->make();
        $overridden = $factory->make(['last_name' => 'Override']);

        // then
        $this->assertSame(['Closure', 'Override'], [$closure->last_name, $overridden->last_name]);
        $this->assertSame(1, $calls);
    }

    /** @test */
    public function it_stores_each_entity_through_the_mappers_factory_insert_once()
    {
        // given
        $this->buildFixtures();
        $mappers = Holloway::instance()->getMappers();
        $spy = new SpyPupMapper;
        $spy->defineRelations();
        Holloway::instance()->setMappers([Pup::class => $spy] + $mappers);

        try {
            // when
            $pups = PupFactory::new()->count(2)->create();
            PupFactory::new()->count(2)->make();
        } finally {
            Holloway::instance()->setMappers($mappers);
        }

        // then
        $this->assertSame($pups->all(), $spy->factoryInserts);
    }

    /** @test */
    public function it_stores_the_entities_of_a_build_in_one_call_when_the_mapper_does_not_override_factory_insert_or_store()
    {
        // given
        $this->buildFixtures();
        $mappers = Holloway::instance()->getMappers();
        $spy = new StoreSpyPackMapper;
        $storeOverride = new class extends PackMapper {
            public array $stored = [];

            public function store($entity) : bool
            {
                $this->stored[] = $entity;

                return parent::store($entity);
            }
        };
        $created = [];
        $spy->registerPersistenceEvent('created', function (Pack $pack) use (&$created) { $created[] = $pack->id; });

        try {
            // when
            Holloway::instance()->setMappers([Pack::class => $spy] + $mappers);
            $spy->defineRelations();
            $packs = PackFactory::new()->count(3)->afterCreating(fn(Pack $pack) => $this->assertNotNull($pack->id))->create();
            $one = PackFactory::new()->create();
            $createdBySpy = $created;

            Holloway::instance()->setMappers([Pack::class => $storeOverride] + $mappers);
            $storeOverride->defineRelations();
            $separately = PackFactory::new()->count(2)->create();
        } finally {
            Holloway::instance()->setMappers($mappers);
        }

        // then
        $this->assertSame([$packs->all()], array_map(fn($stored) => $stored->all(), $spy->storedCollections));
        $this->assertSame([...$packs->pluck('id')->all(), $one->id], $createdBySpy);
        $this->assertSame($separately->all(), $storeOverride->stored);
    }

    /** @test */
    public function it_calls_the_after_making_callbacks_before_the_after_creating_callbacks()
    {
        // given
        $this->buildFixtures();
        $calls = [];
        $factory = PupFactory::new()
            ->afterMaking(function (Pup $pup) use (&$calls) { $calls[] = ['making', $pup->id === null]; })
            ->afterCreating(function (Pup $pup) use (&$calls) { $calls[] = ['creating', Capsule::table('pups')->where('id', $pup->id)->exists()]; });

        // when
        $factory->count(2)->create();
        $factory->make();

        // then
        $this->assertSame([['making', true], ['making', true], ['creating', true], ['creating', true], ['making', true]], $calls);
    }

    /** @test */
    public function its_modifiers_return_a_new_factory_and_leave_the_original_unchanged()
    {
        // given
        $base = PupFactory::new()->recycle($this->packWithKey());

        // when
        $white = $base->state(['coat' => 'white']);
        $many = $base->count(2);
        $called = false;
        $base->afterMaking(function () use (&$called) { $called = true; });

        // then
        $this->assertNotSame($base, $white);
        $this->assertSame('white', $white->make()->coat);
        $this->assertSame('brindle', $base->make()->coat);
        $this->assertInstanceOf(Pup::class, $base->make());
        $this->assertCount(2, $many->make());
        $this->assertFalse($called);
    }

    /** @test */
    public function it_throws_a_clear_exception_for_an_unknown_relationship()
    {
        // given
        $pack = new Pack('Pack');

        // then
        $this->expectException(UknownRelationshipException::class);
        $this->expectExceptionMessage(PupFactory::class . '::for(): the [owner] relationship hasn\'t been defined on the CodeSleeve\Holloway\Tests\Fixtures\Mappers\PupMapper mapper.');

        // when
        PupFactory::new()->for($pack, 'owner');
    }

    /** @test */
    public function it_throws_when_a_relationship_is_of_the_wrong_kind_or_cannot_be_found()
    {
        // then
        $this->assertThrows(
            fn() => PupFactory::new()->has(PackFactory::new(), 'pack'),
            InvalidArgumentException::class,
            'the [pack] relationship on the CodeSleeve\Holloway\Tests\Fixtures\Mappers\PupMapper mapper is a BelongsTo relationship to [' . Pack::class . ']; has() needs a HasOne or HasMany relationship'
        );
        $this->assertThrows(
            fn() => PackFactory::new()->for(new Pack('Pack')),
            UknownRelationshipException::class,
            'the CodeSleeve\Holloway\Tests\Fixtures\Mappers\PackMapper mapper has no BelongsTo relationship to [' . Pack::class . ']'
        );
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
