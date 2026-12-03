<?php

namespace CodeSleeve\Holloway\Tests\PhpStan;

use CodeSleeve\Holloway\PhpStan\Extension\FactoryRelationshipCallsCollector;
use CodeSleeve\Holloway\PhpStan\Extension\FactoryRelationshipRule;
use CodeSleeve\Holloway\PhpStan\Extension\MapperRelationshipsCollector;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * Runs FactoryRelationshipRule over data/factory-relationships.inc together with the fixture mappers that name the
 * fixture factories, so the mappers' relationships are collected the way they are in a project.
 *
 * @extends RuleTestCase<FactoryRelationshipRule>
 */
class FactoryRelationshipRuleTest extends RuleTestCase
{
    protected function getRule() : Rule
    {
        return new FactoryRelationshipRule();
    }

    protected function getCollectors() : array
    {
        return [new MapperRelationshipsCollector(), new FactoryRelationshipCallsCollector()];
    }

    public function testItReportsRelationshipNamesThatTheFactorysMapperDoesNotDeclare() : void
    {
        $mappers = __DIR__ . '/../Fixtures/Mappers';

        $this->analyse([
            __DIR__ . '/data/factory-relationships.inc',
            "$mappers/Mapper.php",
            "$mappers/CollarMapper.php",
            "$mappers/DynamicCollarMapper.php",      // names DynamicCollarFactory; a relationship name isn't literal
            "$mappers/PackMapper.php",
            "$mappers/PackWithFactoryMapper.php",   // names PackFactory; inherits PackMapper's defineRelations()
            "$mappers/PupMapper.php",
            "$mappers/PupWithFactoryMapper.php",    // names PupFactory; inherits PupMapper's defineRelations()
        ], [
            ["PackFactory::has('pupz'): PackWithFactoryMapper has no relationship named 'pupz'.", 17],
            ["PackFactory::has('pupz'): PackWithFactoryMapper has no relationship named 'pupz'.", 18],
            ["PupFactory::for('pakc'): PupWithFactoryMapper has no relationship named 'pakc'.", 19],
            ["PupFactory::hasAttached('pupFood'): PupWithFactoryMapper has no relationship named 'pupFood'.", 20],
        ]);
    }

    public function testItAcceptsANameThatAnyMapperOfTheFactoryDeclaresIncludingItsParents() : void
    {
        $mappers = __DIR__ . '/../Fixtures/Mappers';

        $this->analyse([
            __DIR__ . '/data/factory-relationships-union.inc',
            "$mappers/Mapper.php",
            "$mappers/PupMapper.php",
            "$mappers/PupWithFactoryMapper.php",
            "$mappers/PupWithOwnerMapper.php",      // also names PupFactory; calls parent::defineRelations()
        ], [
            ["PupFactory::for('ownr'): none of PupWithFactoryMapper, PupWithOwnerMapper has a relationship named 'ownr'.", 13],
        ]);
    }

    public static function getAdditionalConfigFiles() : array
    {
        return [__DIR__ . '/../../phpstan/extension.neon'];
    }
}
