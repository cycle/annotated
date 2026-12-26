<?php

declare(strict_types=1);

namespace Cycle\Annotated\Tests\Feature\Common\Relation;

use Cycle\Annotated\Entities;
use Cycle\Annotated\Locator\TokenizerEntityLocator;
use Cycle\Annotated\MergeColumns;
use Cycle\Annotated\MergeIndexes;
use Cycle\Annotated\Tests\Feature\BaseTestCase;
use Cycle\Annotated\Tests\Fixtures\Fixtures1\Collection\BaseCollection;
use Cycle\Database\Schema\AbstractTable;
use Cycle\ORM\Relation;
use Cycle\ORM\SchemaInterface;
use Cycle\ORM\SchemaInterface as Schema;
use Cycle\Schema\Compiler;
use Cycle\Schema\Generator\GenerateRelations;
use Cycle\Schema\Generator\GenerateTypecast;
use Cycle\Schema\Generator\RenderRelations;
use Cycle\Schema\Generator\RenderTables;
use Cycle\Schema\Generator\ResetTables;
use Cycle\Schema\Generator\SyncTables;
use Cycle\Schema\Registry;
use Spiral\Attributes\AttributeReader;
use Spiral\Attributes\ReaderInterface;
use Spiral\Tokenizer\Config\TokenizerConfig;
use Spiral\Tokenizer\Tokenizer;
use Testo\Assert;
use Testo\Data\DataProvider;
use Testo\Test;

final class ManyToManyTest extends BaseTestCase
{
    #[Test]
    public function testPivotWithClassLevelPrimaryKey(): void
    {
        $reader = new AttributeReader();
        $locator = (new Tokenizer(new TokenizerConfig([
            'directories' => [__DIR__ . '/../../../Fixtures/Fixtures31'],
            'exclude' => [],
        ])))->classLocator();

        $r = new Registry($this->dbal);
        (new Compiler())->compile($r, [
            new Entities(new TokenizerEntityLocator($locator, $reader), $reader),
            new MergeColumns($reader),
            new GenerateRelations(),
            new RenderTables(),
            new RenderRelations(),
            new MergeIndexes($reader),
            new SyncTables(),
        ]);

        // The primary key already makes the pair unique.
        Assert::false($r->getTableSchema($r->getEntity('postTag'))->hasIndex(['post_id', 'tag_id']));
        $table = $this->dbal->database()->table('keyed_post_tags');
        Assert::same($table->getPrimaryKeys(), ['post_id', 'tag_id']);
        Assert::true($table->hasForeignKey(['post_id']));
        Assert::true($table->hasForeignKey(['tag_id']));
        Assert::false($table->hasIndex(['post_id', 'tag_id']));
    }

    #[DataProvider('allReadersProvider')]
    #[Test]
    public function testPivotPrimaryKeys(ReaderInterface $reader): void
    {
        $tokenizer = new Tokenizer(new TokenizerConfig([
            'directories' => [__DIR__ . '/../../../Fixtures/Fixtures15'],
            'exclude' => [],
        ]));

        $locator = $tokenizer->classLocator();

        // $this->logger->display();
        $r = new Registry($this->dbal);

        $schema = (new Compiler())->compile($r, [
            new Entities(new TokenizerEntityLocator($locator, $reader), $reader),
            new MergeColumns($reader),
            new GenerateRelations(),
            $t = new RenderTables(),
            new RenderRelations(),
            new MergeIndexes($reader),
            new GenerateTypecast(),
        ]);

        // RENDER!
        $t->getReflector()->run();

        $table = current(array_filter(
            $t->getReflector()->getTables(),
            static fn(AbstractTable $t): bool => str_contains($t->getName(), 'context'),
        ));
        assert($table instanceof AbstractTable);

        // Check MTM relation in the Schema
        Assert::same($schema['post'][Schema::RELATIONS]['tags'][Relation::TYPE], Relation::MANY_TO_MANY);
        Assert::same($schema['post'][Schema::RELATIONS]['tags'][Relation::TARGET], 'tag');
        Assert::same($schema['post'][Schema::RELATIONS]['tags'][Relation::SCHEMA][Relation::THROUGH_ENTITY], 'context');

        // Check table
        Assert::count($table->getIndexes(), 1);
    }

    #[DataProvider('allReadersProvider')]
    #[Test]
    public function testRelation(ReaderInterface $reader): void
    {
        $r = new Registry($this->dbal);

        $schema = (new Compiler())->compile($r, [
            new Entities(new TokenizerEntityLocator($this->locator, $reader), $reader),
            new ResetTables(),
            new MergeColumns($reader),
            new GenerateRelations(),
            new RenderTables(),
            new RenderRelations(),
            new MergeIndexes($reader),
            new SyncTables(),
            new GenerateTypecast(),
        ]);

        Assert::array($schema['withTable'][Schema::RELATIONS])->hasKeys('tags');

        Assert::same($schema['withTable'][Schema::RELATIONS]['tags'][Relation::TYPE], Relation::MANY_TO_MANY);

        Assert::same($schema['withTable'][Schema::RELATIONS]['tags'][Relation::TARGET], 'tag');

        Assert::same($schema['withTable'][Schema::RELATIONS]['tags'][Relation::SCHEMA][Relation::THROUGH_ENTITY], 'tagContext');

        Assert::same($schema['withTable'][Schema::RELATIONS]['tags'][Relation::SCHEMA][Relation::THROUGH_INNER_KEY], ['withTable_id']);

        Assert::same($schema['withTable'][Schema::RELATIONS]['tags'][Relation::SCHEMA][Relation::THROUGH_OUTER_KEY], ['tag_id']);

        Assert::same($schema['withTable'][Schema::RELATIONS]['tags'][Relation::SCHEMA][Relation::WHERE], ['id' => ['>=' => '1']]);
        Assert::same($schema['withTable'][Schema::RELATIONS]['tags'][Relation::SCHEMA][Relation::ORDER_BY], ['id' => 'DESC']);
        Assert::same($schema['withTable'][Schema::RELATIONS]['tags'][Relation::SCHEMA][Relation::COLLECTION_TYPE], BaseCollection::class);
    }

    #[Test]
    public function testInnerOuterKeys(): void
    {
        $tokenizer = new Tokenizer(
            new TokenizerConfig([
                'directories' => [__DIR__ . '/../../../Fixtures/Fixtures18'],
                'exclude' => [],
            ]),
        );
        $reader = new AttributeReader();

        $locator = $tokenizer->classLocator();

        $r = new Registry($this->dbal);

        $schema = (new Compiler())->compile($r, [
            new Entities(new TokenizerEntityLocator($locator, $reader), $reader),
            new MergeColumns($reader),
            new GenerateRelations(),
            $t = new RenderTables(),
            new RenderRelations(),
            new MergeIndexes($reader),
            new GenerateTypecast(),
        ]);

        // RENDER!
        $t->getReflector()->run();

        $checks = [
            /** @see \Cycle\Annotated\Tests\Fixtures\Fixtures18\Booking::$reservations0 */
            ['reservations0', 'bid', 'rid',  'booking_bid', 'booking_reservation_rid'],
            /** @see \Cycle\Annotated\Tests\Fixtures\Fixtures18\Booking::$reservations1 */
            ['reservations1', 'reserv_id', 'booking_id',  'booking_reservation_rid', 'booking_bid'],
            /** @see \Cycle\Annotated\Tests\Fixtures\Fixtures18\Booking::$reservations2 */
            ['reservations2', 'reserv_id', 'booking_id',  'booking_reservation_rid', 'booking_bid'],
            /** @see \Cycle\Annotated\Tests\Fixtures\Fixtures18\Booking::$reservations3 */
            // ['reservations2', 'undefined_field_mtm1', 'undefined_field_mtm2',  'undefined_field_mtm3', 'undefined_field_mtm4'],
        ];

        foreach ($checks as [$name, $innerKey, $outerKey, $throughInnerKey, $throughOuterKey]) {
            $relation = $schema['booking'][SchemaInterface::RELATIONS][$name];
            $innerKey = (array) $innerKey;
            $outerKey = (array) $outerKey;
            $throughInnerKey = (array) $throughInnerKey;
            $throughOuterKey = (array) $throughOuterKey;

            Assert::same($relation[Relation::TYPE], Relation::MANY_TO_MANY, "$name: relation type");
            Assert::same((array) $relation[Relation::SCHEMA][Relation::INNER_KEY], $innerKey, "$name: Inner Key");
            Assert::same((array) $relation[Relation::SCHEMA][Relation::OUTER_KEY], $outerKey, "$name: Outer Key");
            Assert::same((array) $relation[Relation::SCHEMA][Relation::THROUGH_INNER_KEY], $throughInnerKey, "$name: Through inner Key");
            Assert::same((array) $relation[Relation::SCHEMA][Relation::THROUGH_OUTER_KEY], $throughOuterKey, "$name: Through outer Key");
        }
        Assert::array($schema['booking_reservation'][SchemaInterface::COLUMNS])->doesNotHaveKeys('booking_id_column');
    }
}
