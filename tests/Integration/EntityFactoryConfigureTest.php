<?php

namespace CodeSleeve\Holloway\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use CodeSleeve\Holloway\Holloway;
use CodeSleeve\Holloway\Tests\Fixtures\Entities\{Collar, Pack, Pup};
use CodeSleeve\Holloway\Tests\Fixtures\Factories\{ConfiguredPackFactory, ConfiguredPupFactory, PupFactory};
use CodeSleeve\Holloway\Tests\Helpers\CanBuildTestFixtures;

/**
 * configure(): the defaults every new factory starts with. ConfiguredPackFactory gives every pack a white pup;
 * ConfiguredPupFactory gives every pup a 'Default Pack', a green collar and the last name 'Configured'. The mappers
 * declare these factories, so relationships given by name are built with them (and their own configure()).
 */
class EntityFactoryConfigureTest extends TestCase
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
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\PackWithConfiguredFactoryMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\PupFoodWithFactoryMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\PupWithConfiguredFactoryMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\UserMapper',
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function rowCounts() : array
    {
        return collect(['packs', 'pups', 'collars', 'companies'])
            ->mapWithKeys(fn($table) => [$table => Capsule::table($table)->count()])
            ->all();
    }

    /**
     * @param  array<string, int>  $before
     * @return array<string, int>
     */
    private function newRows(array $before) : array
    {
        $after = $this->rowCounts();

        return array_filter(array_map(fn($table) => $after[$table] - $before[$table], array_combine(array_keys($before), array_keys($before))));
    }

    /**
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

    private function assertDefaultPup(Pack $pack) : void
    {
        $this->assertCount(1, $pack->pups);

        $pup = $pack->pups->first();

        // The pup comes from the factory that the pup mapper declares, so its own configure() ran too.
        $this->assertSame(['white', 'Configured'], [$pup->coat, $pup->last_name]);
        $this->assertSame($pack, $pup->pack);
        $this->assertInstanceOf(Collar::class, $pup->collar);
        $this->assertSame('green', $pup->collar->color);
    }

    /** @test */
    public function create_gives_each_entity_its_default_children()
    {
        // given
        $this->buildFixtures();
        $before = $this->rowCounts();

        // when
        $pack = ConfiguredPackFactory::new()->create();

        // then
        $this->assertDefaultPup($pack);
        $this->assertSame(['white'], Capsule::table('pups')->where('pack_id', $pack->id)->pluck('coat')->all());
        $this->assertSame('green', Capsule::table('collars')->where('pup_id', $pack->pups[0]->id)->value('color'));
        $this->assertSame(['packs' => 1, 'pups' => 1, 'collars' => 1, 'companies' => 1], $this->newRows($before));
    }

    /** @test */
    public function make_gives_each_entity_its_default_children_without_a_query()
    {
        // given
        $pack = null;

        // when
        $queries = $this->queriesOf(function () use (&$pack) {
            $pack = ConfiguredPackFactory::new()->make();
        });

        // then
        $this->assertSame([], $queries);
        $this->assertNull($pack->id);
        $this->assertDefaultPup($pack);
    }

    /** @test */
    public function an_explicit_has_replaces_the_default_children_of_that_relationship()
    {
        // given
        $this->buildFixtures();

        // when
        $byName = ConfiguredPackFactory::new()->has('pups', 2)->create();
        $byFactory = ConfiguredPackFactory::new()->has(PupFactory::new()->count(3), 'pups')->make();

        // then
        $this->assertSame(['brindle', 'brindle'], Capsule::table('pups')->where('pack_id', $byName->id)->pluck('coat')->all());
        $this->assertSame(['brindle', 'brindle', 'brindle'], $byFactory->pups->map(fn(Pup $pup) => $pup->coat)->all());
    }

    /** @test */
    public function explicit_has_calls_on_the_same_relationship_still_add_up()
    {
        // when
        $pack = ConfiguredPackFactory::new()->has('pups', 2, ['coat' => 'black'])->has('pups', 1, ['coat' => 'brown'])->make();

        // then
        $this->assertSame(['black', 'black', 'brown'], $pack->pups->map(fn(Pup $pup) => $pup->coat)->all());
    }

    /** @test */
    public function a_default_parent_is_built_unless_for_or_its_foreign_key_replaces_it()
    {
        // given
        $this->buildFixtures();
        $pack = Holloway::instance()->getMapper(Pack::class)->find(1);
        $before = $this->rowCounts();

        // when
        $defaulted = ConfiguredPupFactory::new()->create();
        $packsAfterDefault = $this->newRows($before)['packs'];
        $given = ConfiguredPupFactory::new()->for($pack)->create();
        $keyed = ConfiguredPupFactory::new()->create(['pack_id' => 2]);
        $stated = ConfiguredPupFactory::new()->state(['pack_id' => 1])->create();
        $related = ConfiguredPupFactory::new()->create(['pack' => $pack]);

        // then
        $this->assertSame('Default Pack', $defaulted->pack->name);
        $this->assertSame($defaulted->pack->id, $defaulted->pack_id);

        // The default pack is built by its own factory, so it also gets its own default pup.
        $this->assertSame(2, Capsule::table('pups')->where('pack_id', $defaulted->pack_id)->count());

        $this->assertSame([$pack, 1], [$given->pack, $given->pack_id]);
        $this->assertSame(2, $keyed->pack_id);
        $this->assertSame(1, $stated->pack_id);
        $this->assertSame([$pack, 1], [$related->pack, $related->pack_id]);
        $this->assertSame(1, $packsAfterDefault);
        $this->assertSame(1, $this->newRows($before)['packs']);
    }

    /** @test */
    public function callbacks_added_in_configure_run_before_the_ones_added_later()
    {
        // given
        $seen = [];

        // when
        ConfiguredPupFactory::new()
            ->afterMaking(function (Pup $pup) use (&$seen) { $seen[] = $pup->last_name; })
            ->state(['last_name' => 'Stated'])
            ->make();

        // then
        $this->assertSame(['Configured'], $seen);
    }

    /** @test */
    public function a_counted_factory_gives_each_entity_its_own_default_children()
    {
        // given
        $this->buildFixtures();

        // when
        $created = ConfiguredPackFactory::new()->count(3)->create();
        $made = ConfiguredPackFactory::new()->count(3)->make();

        // then
        foreach ([$created, $made] as $packs) {
            $packs->each(fn(Pack $pack) => $this->assertDefaultPup($pack));
            $this->assertCount(3, $packs->map(fn(Pack $pack) => spl_object_id($pack->pups[0]))->unique());
        }

        $this->assertSame([1, 1, 1], $created->map(fn(Pack $pack) => Capsule::table('pups')->where('pack_id', $pack->id)->count())->all());
    }

    /** @test */
    public function new_configures_a_factory_once_and_modifiers_do_not_configure_it_again()
    {
        // given
        ConfiguredPackFactory::$configureCalls = 0;

        // when
        $factory = ConfiguredPackFactory::new()
            ->state(['name' => 'Once'])
            ->afterMaking(fn() => null)
            ->recycle(new Pack('Recycled'))
            ->count(2)
            ->state(['name' => 'Still once']);

        // then
        $this->assertSame(1, ConfiguredPackFactory::$configureCalls);
        $this->assertSame(2, $factory->getCount());
    }
}
