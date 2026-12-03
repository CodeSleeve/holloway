<?php

namespace CodeSleeve\Holloway\Tests\Integration;

use InvalidArgumentException;
use Faker\Factory as FakerFactory;
use Faker\Generator as Faker;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Support\Collection;
use CodeSleeve\Holloway\{Factory, Holloway, HollowayServiceProvider};
use CodeSleeve\Holloway\Tests\Fixtures\Entities\{Pack, PlainPack, Pup};
use CodeSleeve\Holloway\Tests\Fixtures\Factories\{PackFactory, PupFactory};
use CodeSleeve\Holloway\Tests\Fixtures\Mappers\SpyPupMapper;
use CodeSleeve\Holloway\Tests\Helpers\CanBuildTestFixtures;

class FactoryTest extends TestCase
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
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\PlainPackMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\PupFoodMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\PupMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\UserMapper',
        ]);
    }

    /**
     * @return Factory
     */
    private function factory() : Factory
    {
        // There is no directory of factories, so the definition is added here.
        $factory = Factory::construct(FakerFactory::create(), __DIR__ . '/no-factories', Holloway::instance());

        $factory->define(Pup::class, function (Faker $faker) {
            return [
                'pack_id'    => 1,
                'first_name' => $faker->firstName,
                'last_name'  => fn() => 'Factory',
                'coat'       => 'brindle',
            ];
        });

        return $factory;
    }

    /** @test */
    public function it_makes_an_entity_from_a_factory_definition_without_storing_it()
    {
        // given
        $this->buildFixtures();

        // when
        $pup = $this->factory()->of(Pup::class)->make();

        // then
        $this->assertInstanceOf(Pup::class, $pup);
        $this->assertSame('brindle', $pup->coat);
        $this->assertSame('Factory', $pup->last_name);
        $this->assertSame(6, Capsule::table('pups')->count());
    }

    /** @test */
    public function it_lets_the_attributes_of_a_definition_be_overridden()
    {
        // when
        $pup = $this->factory()->of(Pup::class)->make(['coat' => 'spotted']);

        // then
        $this->assertSame('spotted', $pup->coat);
    }

    /** @test */
    public function it_makes_as_many_entities_as_it_is_asked_to()
    {
        // when
        $pups = $this->factory()->of(Pup::class)->times(3)->make();

        // then
        $this->assertInstanceOf(Collection::class, $pups);
        $this->assertCount(3, $pups);
    }

    /** @test */
    public function it_stores_the_entities_it_creates()
    {
        // given
        $this->buildFixtures();

        // when
        $pup = $this->factory()->of(Pup::class)->create(['first_name' => 'Fixture']);

        // then
        $this->assertNotNull($pup->id);
        $this->assertSame('Fixture', Capsule::table('pups')->where('id', $pup->id)->value('first_name'));
        $this->assertSame(7, Capsule::table('pups')->count());
    }

    /** @test */
    public function it_runs_the_after_making_callbacks_on_the_entities_it_makes()
    {
        // given
        $factory = $this->factory();
        $factory->afterMaking(Pup::class, fn(Pup $pup, Faker $faker) => $pup->setCoat('after making'));

        // when
        $pup = $factory->of(Pup::class)->make();
        $pups = $factory->of(Pup::class)->times(2)->make();

        // then
        $this->assertSame('after making', $pup->coat);
        $this->assertSame(['after making', 'after making'], $pups->map(fn($pup) => $pup->coat)->all());
    }

    /** @test */
    public function it_runs_the_after_creating_callbacks_once_per_entity_after_storing_it()
    {
        // given
        $this->buildFixtures();
        $stored = [];
        $factory = $this->factory();
        $factory->afterCreating(Pup::class, function (Pup $pup) use (&$stored) {
            $stored[] = Capsule::table('pups')->where('id', $pup->id)->exists();
        });

        // when
        $factory->of(Pup::class)->create();
        $factory->of(Pup::class)->times(3)->create();

        // then
        $this->assertSame([true, true, true, true], $stored);
    }

    /** @test */
    public function it_does_not_run_after_creating_callbacks_when_it_only_makes()
    {
        // given
        $calls = 0;
        $factory = $this->factory();
        $factory->afterCreating(Pup::class, function () use (&$calls) { $calls++; });

        // when
        $factory->of(Pup::class)->times(2)->make();

        // then
        $this->assertSame(0, $calls);
    }

    /** @test */
    public function it_runs_the_after_callbacks_of_the_active_states_only()
    {
        // given
        $this->buildFixtures();
        $calls = [];
        $factory = $this->factory();
        $factory->state(Pup::class, 'spotted', ['coat' => 'spotted']);
        $factory->afterMakingState(Pup::class, 'spotted', function () use (&$calls) { $calls[] = 'making'; });
        $factory->afterCreatingState(Pup::class, 'spotted', function () use (&$calls) { $calls[] = 'creating'; });

        // when
        $factory->of(Pup::class)->create();
        $this->assertSame([], $calls);
        $factory->of(Pup::class)->state('spotted')->create();

        // then
        $this->assertSame(['making', 'creating'], $calls);
    }

    /** @test */
    public function it_runs_after_making_callbacks_before_after_creating_callbacks_when_creating()
    {
        // given
        $this->buildFixtures();
        $calls = [];
        $factory = $this->factory();
        $factory->afterMaking(Pup::class, function () use (&$calls) { $calls[] = 'making'; });
        $factory->afterCreating(Pup::class, function () use (&$calls) { $calls[] = 'creating'; });

        // when
        $factory->of(Pup::class)->times(2)->create();

        // then
        $this->assertSame(['making', 'making', 'creating', 'creating'], $calls);
    }

    /** @test */
    public function it_fills_entities_through_the_mappers_factory_fill_method()
    {
        // given
        $this->buildFixtures();
        $factory = $this->factory();
        $factory->define(PlainPack::class, fn(Faker $faker) => ['name' => 'Plain Pack']);

        // when
        $made = $factory->of(PlainPack::class)->make();
        $created = $factory->of(PlainPack::class)->create(['name' => 'Stored Plain Pack']);

        // then
        $this->assertFalse(method_exists($made, 'mapperFill'));
        $this->assertSame('Plain Pack', $made->name());
        $this->assertNull($made->id());
        $this->assertNotNull($created->id());
        $this->assertSame('Stored Plain Pack', Capsule::table('packs')->where('id', $created->id())->value('name'));
    }

    /** @test */
    public function it_creates_the_entity_of_a_builder_attribute_and_uses_its_key()
    {
        // given
        $factory = $this->factory();
        $factory->define(Pack::class, fn(Faker $faker) => ['name' => 'Factory Pack']);

        // when
        $pup = $factory->of(Pup::class)->create(['pack_id' => $factory->of(Pack::class)]);

        // then
        $packId = Capsule::table('packs')->where('name', 'Factory Pack')->value('id');
        $this->assertNotNull($packId);
        $this->assertSame($packId, $pup->pack_id);
        $this->assertSame($packId, Capsule::table('pups')->where('id', $pup->id)->value('pack_id'));
    }

    /** @test */
    public function it_creates_a_separate_entity_for_each_entity_that_uses_a_builder_attribute()
    {
        // given
        $factory = $this->factory();
        $count = 0;
        $factory->define(Pack::class, function (Faker $faker) use (&$count) {
            return ['name' => 'Factory Pack ' . ++$count];
        });

        // when
        $pups = $factory->of(Pup::class)->times(2)->create(['pack_id' => $factory->of(Pack::class)]);

        // then
        $this->assertCount(2, $pups);
        $this->assertNotSame($pups[0]->pack_id, $pups[1]->pack_id);
        $this->assertSame(2, Capsule::table('packs')->where('name', 'like', 'Factory Pack %')->count());
    }

    /** @test */
    public function it_creates_many_entities_from_a_list_of_attributes()
    {
        // given
        $this->buildFixtures();

        // when
        $pups = $this->factory()->of(Pup::class)->createMany([['first_name' => 'One'], ['first_name' => 'Two']]);

        // then
        $this->assertInstanceOf(Collection::class, $pups);
        $this->assertSame(['One', 'Two'], $pups->map(fn(Pup $pup) => $pup->first_name)->all());
        $this->assertCount(2, $pups->filter(fn(Pup $pup) => $pup->id !== null));
        $this->assertSame(8, Capsule::table('pups')->count());
    }

    /** @test */
    public function it_creates_nothing_when_create_many_is_given_no_attributes()
    {
        // given
        $this->buildFixtures();

        // when
        $pups = $this->factory()->of(Pup::class)->createMany([]);

        // then
        $this->assertInstanceOf(Collection::class, $pups);
        $this->assertCount(0, $pups);
        $this->assertSame(6, Capsule::table('pups')->count());
    }

    /** @test */
    public function it_resolves_the_holloway_manager_from_the_container_when_it_is_not_given()
    {
        // given
        $previous = Container::getInstance();
        $container = new Container;
        $container->instance(Holloway::class, Holloway::instance());
        Container::setInstance($container);

        try {
            // when
            $factory = Factory::construct(FakerFactory::create(), __DIR__ . '/no-factories');
            $factory->define(Pup::class, fn() => ['pack_id' => 1, 'first_name' => 'Resolved', 'last_name' => 'Pup', 'coat' => 'brindle']);

            // then
            $this->assertSame('Resolved', $factory->of(Pup::class)->make()->first_name);
        } finally {
            Container::setInstance($previous);
        }
    }

    /** @test */
    public function it_throws_a_clear_exception_when_there_is_no_manager_to_resolve()
    {
        // given
        $previous = Container::getInstance();
        Container::setInstance(new Container);

        try {
            // then
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('No Holloway manager was given');

            // when
            Factory::construct(FakerFactory::create(), __DIR__ . '/no-factories');
        } finally {
            Container::setInstance($previous);
        }
    }

    /** @test */
    public function it_does_not_need_the_container_when_a_manager_is_given()
    {
        // given
        $previous = Container::getInstance();
        Container::setInstance(new Container);

        try {
            // when
            $factory = Factory::construct(FakerFactory::create(), __DIR__ . '/no-factories', Holloway::instance());
            $factory->define(Pup::class, fn() => ['pack_id' => 1, 'first_name' => 'Given', 'last_name' => 'Pup', 'coat' => 'brindle']);

            // then
            $this->assertSame('Given', $factory->of(Pup::class)->make()->first_name);
        } finally {
            Container::setInstance($previous);
        }
    }

    /** @test */
    public function it_throws_when_there_is_no_definition_for_an_entity()
    {
        // then
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unable to locate factory for [' . Pack::class . ']');

        // when
        $this->factory()->of(Pack::class)->make();
    }

    /** @test */
    public function it_passes_the_callers_attributes_to_the_definition()
    {
        // given
        $factory = $this->factory();
        $factory->define(Pup::class, function (Faker $faker, array $attributes) {
            return ['pack_id' => 1, 'first_name' => 'Pup', 'last_name' => ($attributes['coat'] ?? 'none') . ' coat', 'coat' => 'brindle'];
        });

        // when
        $pup = $factory->of(Pup::class)->make(['coat' => 'white']);

        // then
        $this->assertSame('white coat', $pup->last_name);
        $this->assertSame('white', $pup->coat);
    }

    /** @test */
    public function it_applies_states_given_as_a_list_or_as_arguments_in_order_and_replaces_earlier_states()
    {
        // given
        $factory = $this->factory();
        $factory->state(Pup::class, 'white', ['coat' => 'white']);
        $factory->state(Pup::class, 'black', ['coat' => 'black']);
        $factory->state(Pup::class, 'named', function (Faker $faker, array $attributes) {
            return ['first_name' => 'Named ' . ($attributes['last_name'] ?? 'Pup')];
        });

        // when
        $listed = $factory->of(Pup::class)->states(['white', 'black'])->make();
        $arguments = $factory->of(Pup::class)->states('black', 'white', 'named')->make(['last_name' => 'Override']);
        $builder = $factory->of(Pup::class);
        $builder->states('white');
        $builder->state('named');
        $replaced = $builder->make();

        // then
        $this->assertSame('black', $listed->coat);
        $this->assertSame(['white', 'Named Override', 'Override'], [$arguments->coat, $arguments->first_name, $arguments->last_name]);
        $this->assertSame(['brindle', 'Named Pup'], [$replaced->coat, $replaced->first_name]);    // a state only sees the caller's attributes
    }

    /** @test */
    public function it_throws_when_a_state_is_unknown_unless_it_only_has_callbacks()
    {
        // given
        $factory = $this->factory();
        $calls = [];
        $factory->afterMakingState(Pup::class, 'tracked', function () use (&$calls) { $calls[] = 'tracked'; });

        // when
        $factory->of(Pup::class)->state('tracked')->make();

        // then
        $this->assertSame(['tracked'], $calls);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unable to locate [unknown] state for [' . Pup::class . ']');
        $factory->of(Pup::class)->state('unknown')->make();
    }

    /** @test */
    public function it_keeps_the_amount_and_states_it_is_given_on_the_same_builder()
    {
        // given
        $this->buildFixtures();
        $factory = $this->factory();
        $factory->state(Pup::class, 'white', ['coat' => 'white']);
        $builder = $factory->of(Pup::class);

        // when
        $builder->times(2);
        $builder->state('white');
        $pups = $builder->create();

        // then
        $this->assertCount(2, $pups);
        $this->assertSame(['white', 'white'], $pups->map(fn(Pup $pup) => $pup->coat)->all());
        $this->assertSame(8, Capsule::table('pups')->count());
    }

    /** @test */
    public function it_makes_an_empty_collection_when_asked_for_no_entities()
    {
        // when
        $pups = $this->factory()->of(Pup::class)->times(0)->make();

        // then
        $this->assertInstanceOf(Collection::class, $pups);
        $this->assertCount(0, $pups);
    }

    /** @test */
    public function it_returns_the_raw_attributes_of_a_definition()
    {
        // when
        $one = $this->factory()->of(Pup::class)->raw(['coat' => 'white']);
        $many = $this->factory()->of(Pup::class)->times(2)->raw();
        $none = $this->factory()->of(Pup::class)->times(0)->raw();

        // then
        $this->assertSame(['pack_id' => 1, 'last_name' => 'Factory', 'coat' => 'white'], array_diff_key($one, ['first_name' => true]));
        $this->assertCount(2, $many);
        $this->assertSame('Factory', $many[1]['last_name']);
        $this->assertSame([], $none);
    }

    /** @test */
    public function it_returns_a_closure_that_creates_the_entity_when_it_is_lazy()
    {
        // given
        $this->buildFixtures();
        $lazy = $this->factory()->of(Pup::class)->lazy(['first_name' => 'Lazy']);
        $this->assertSame(6, Capsule::table('pups')->count());

        // when
        $pup = $lazy();

        // then
        $this->assertSame('Lazy', $pup->first_name);
        $this->assertSame(7, Capsule::table('pups')->count());
    }

    /** @test */
    public function it_inserts_a_single_entity_or_the_whole_collection_through_factory_insert_once()
    {
        // given
        $this->buildFixtures();
        $mappers = Holloway::instance()->getMappers();
        $spy = new SpyPupMapper;
        $spy->defineRelations();
        Holloway::instance()->setMappers([Pup::class => $spy] + $mappers);

        try {
            // when
            $pup = $this->factory()->of(Pup::class)->create();
            $pups = $this->factory()->of(Pup::class)->times(2)->create();
        } finally {
            Holloway::instance()->setMappers($mappers);
        }

        // then
        $this->assertCount(2, $spy->factoryInserts);
        $this->assertSame($pup, $spy->factoryInserts[0]);
        $this->assertSame($pups, $spy->factoryInserts[1]);
    }

    /** @test */
    public function a_legacy_builder_can_be_given_to_has_and_its_entities_get_the_parents_key()
    {
        // given
        $this->buildFixtures();
        $packs = Capsule::table('packs')->count();

        // when
        $pack = PackFactory::new()->has($this->factory()->of(Pup::class)->times(2), 'pups')->create();

        // then
        $this->assertCount(2, $pack->pups);
        $this->assertSame([$pack->id, $pack->id], $pack->pups->map(fn(Pup $pup) => $pup->pack_id)->all());
        $this->assertSame(2, Capsule::table('pups')->where('pack_id', $pack->id)->count());
        $this->assertSame($packs + 1, Capsule::table('packs')->count());
    }

    /** @test */
    public function a_legacy_builder_can_be_given_to_for_and_as_an_attribute_of_a_class_based_factory()
    {
        // given
        $this->buildFixtures();
        $factory = $this->factory();
        $factory->define(Pack::class, fn(Faker $faker) => ['name' => 'Legacy Pack']);

        // when
        $pup = PupFactory::new()->for($factory->of(Pack::class))->create();
        $related = PupFactory::new()->create(['pack' => $factory->of(Pack::class)]);

        // then
        $this->assertSame('Legacy Pack', $pup->pack->name);
        $this->assertSame($pup->pack->id, $pup->pack_id);
        $this->assertSame('Legacy Pack', $related->pack->name);
        $this->assertSame($related->pack->id, $related->pack_id);
        $this->assertSame(2, Capsule::table('packs')->where('name', 'Legacy Pack')->count());
    }

    /** @test */
    public function a_class_based_factory_can_be_an_attribute_of_a_legacy_definition()
    {
        // given
        $this->buildFixtures();

        // when
        $pup = $this->factory()->of(Pup::class)->create(['pack_id' => PackFactory::new()->state(['name' => 'Class Pack'])]);

        // then
        $this->assertSame(Capsule::table('packs')->where('name', 'Class Pack')->value('id'), $pup->pack_id);
    }

    /** @test */
    public function the_factory_of_a_legacy_builder_is_not_changed_by_later_changes_to_the_builder()
    {
        // given
        $factory = $this->factory();
        $factory->state(Pup::class, 'white', ['coat' => 'white']);
        $builder = $factory->of(Pup::class);
        $entityFactory = $builder->toEntityFactory();

        // when
        $builder->state('white')->times(2);

        // then
        $this->assertSame('brindle', $entityFactory->make()->coat);
        $this->assertSame(['white', 'white'], $builder->make()->map(fn(Pup $pup) => $pup->coat)->all());
    }

    /** @test */
    public function the_service_provider_registers_without_needing_anything()
    {
        // when
        $result = (new HollowayServiceProvider(new Container))->register();

        // then
        $this->assertNull($result);
    }
}
