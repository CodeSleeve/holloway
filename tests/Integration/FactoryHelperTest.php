<?php

namespace CodeSleeve\Holloway\Tests\Integration;

use Faker\Factory as FakerFactory;
use Faker\Generator as Faker;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Support\Collection;
use CodeSleeve\Holloway\{Factory, FactoryBuilder, Holloway};
use CodeSleeve\Holloway\Tests\Fixtures\Entities\{Pack, Pup};
use CodeSleeve\Holloway\Tests\Fixtures\Factories\PupFactory;
use CodeSleeve\Holloway\Tests\Fixtures\Mappers\{PupMapper, PupWithFactoryMapper};
use CodeSleeve\Holloway\Tests\Helpers\CanBuildTestFixtures;

use function CodeSleeve\Holloway\factory;

require_once __DIR__ . '/../../src/Helpers.php';

class FactoryHelperTest extends TestCase
{
    use CanBuildTestFixtures {
        setUp as setUpFixtures;
        tearDown as tearDownFixtures;
    }

    private Container $previousContainer;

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
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\PupWithFactoryMapper',
            'CodeSleeve\Holloway\Tests\Fixtures\Mappers\UserMapper',
        ]);
    }

    public function setUp() : void
    {
        $this->setUpFixtures();

        // The legacy registry, bound in the container as an application would bind it.
        $factory = Factory::construct(FakerFactory::create(), __DIR__ . '/no-factories', Holloway::instance());
        $factory->define(Pack::class, fn(Faker $faker) => ['name' => 'Legacy Pack']);

        $this->previousContainer = Container::getInstance();
        $container = new Container;
        $container->instance(Factory::class, $factory);
        Container::setInstance($container);
    }

    public function tearDown() : void
    {
        Container::setInstance($this->previousContainer);
        $this->tearDownFixtures();
    }

    /** @test */
    public function it_returns_the_factory_that_the_entitys_mapper_declares()
    {
        // given
        $this->buildFixtures();
        $before = Capsule::table('pups')->count();

        // when
        $factory = factory(Pup::class);
        $pups = factory(Pup::class, 2)->create();

        // then
        $this->assertSame(PupFactory::class, Holloway::instance()->getMapper(Pup::class)->getFactory());
        $this->assertInstanceOf(PupFactory::class, $factory);
        $this->assertInstanceOf(Pup::class, $factory->make());
        $this->assertInstanceOf(Collection::class, $pups);
        $this->assertSame($before + 2, Capsule::table('pups')->count());
    }

    /** @test */
    public function a_declared_factory_takes_the_calls_written_for_the_legacy_api()
    {
        // given
        $this->buildFixtures();

        // when
        $pups = factory(Pup::class, 2)->states('white')->create(['last_name' => 'Legacy Call']);
        $named = factory(Pup::class, 'default')->make();

        // then
        $this->assertSame(['white', 'white'], $pups->map(fn(Pup $pup) => $pup->coat)->all());
        $this->assertSame(2, Capsule::table('pups')->where('last_name', 'Legacy Call')->where('coat', 'white')->count());
        $this->assertInstanceOf(Collection::class, $named);
        $this->assertCount(1, $named);
    }

    /** @test */
    public function it_returns_a_legacy_builder_when_the_mapper_declares_no_factory()
    {
        // when
        $builder = factory(Pack::class);
        $packs = factory(Pack::class, 2)->make();

        // then
        $this->assertNull(Holloway::instance()->getMapper(Pack::class)->getFactory());
        $this->assertInstanceOf(FactoryBuilder::class, $builder);
        $this->assertSame('Legacy Pack', $builder->make()->name);
        $this->assertSame(['Legacy Pack', 'Legacy Pack'], $packs->map(fn(Pack $pack) => $pack->name)->all());
    }

    /** @test */
    public function a_mapper_declares_no_factory_by_default()
    {
        // then
        $this->assertNull((new PupMapper)->getFactory());
        $this->assertSame(PupFactory::class, (new PupWithFactoryMapper)->getFactory());
    }
}
