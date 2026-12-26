<?php

declare(strict_types=1);

namespace Cycle\Annotated\Tests\Feature\Common;

use Cycle\Annotated\MergeIndexes;
use Cycle\Annotated\Tests\Feature\BaseTestCase;
use Cycle\Annotated\Tests\Fixtures\Fixtures30\ChildEntity;
use Cycle\Annotated\Tests\Fixtures\Fixtures30\ChildWithKey;
use Cycle\Annotated\Tests\Fixtures\Fixtures30\CompositeKey;
use Cycle\Annotated\Tests\Fixtures\Fixtures30\KeyWithIndex;
use Cycle\Annotated\Tests\Fixtures\Fixtures30\ReversedCompositeKey;
use Cycle\Annotated\Tests\Fixtures\Fixtures30\Subject;
use Cycle\Annotated\Tests\Fixtures\Fixtures30\SubjectMapper;
use Cycle\Annotated\Tests\Fixtures\Fixtures30\SubjectRepository;
use Cycle\Annotated\Tests\Fixtures\Fixtures30\SubjectScope;
use Cycle\Annotated\Tests\Fixtures\Fixtures30\SubjectSource;
use Cycle\Database\Schema\AbstractTable;
use Cycle\Schema\Definition\Entity;
use Cycle\Schema\Definition\Field;
use Cycle\Schema\Registry;
use Cycle\Testing\Database\Attribute\ExceptDriver;
use Cycle\Testing\Database\Driver;
use Spiral\Attributes\AttributeReader;
use Testo\Assert;
use Testo\Test;

#[Test]
final class MergeIndexesTest extends BaseTestCase
{
    public function rendersIndexesDeclaredOnRelatedClasses(): void
    {
        $registry = new Registry($this->dbal);
        $entity = $this->entity($registry, 'subject', Subject::class);
        $entity->setMapper(SubjectMapper::class);
        $entity->setRepository(SubjectRepository::class);
        $entity->setSource(SubjectSource::class);
        $entity->setScope(SubjectScope::class);
        foreach (['mapper', 'repository', 'source', 'scope'] as $name) {
            $registry->getTableSchema($entity)->string($name . '_column');
        }

        (new MergeIndexes(new AttributeReader()))->run($registry);

        $table = $registry->getTableSchema($entity);
        Assert::true($table->hasIndex(['mapper_column']));
        Assert::true($table->hasIndex(['repository_column']));
        Assert::true($table->hasIndex(['source_column']));
        Assert::true($table->hasIndex(['scope_column']));
    }

    public function rendersIndexesOfAChildIntoTheParentTable(): void
    {
        $registry = new Registry($this->dbal);
        $parent = $this->entity($registry, 'subject', Subject::class);
        $registry->registerChildWithoutMerge($parent, (new Entity())->setRole('child')->setClass(ChildEntity::class));
        $registry->getTableSchema($parent)->string('child_column');

        (new MergeIndexes(new AttributeReader()))->run($registry);

        Assert::true($registry->getTableSchema($parent)->hasIndex(['child_column']));
    }

    public function setsThePrimaryColumnsOfTheEntity(): void
    {
        $registry = new Registry($this->dbal);
        $entity = $this->entity($registry, 'compositeKey', CompositeKey::class);
        $entity->getFields()->set('a', (new Field())->setType('integer')->setColumn('a'));
        $entity->getFields()->set('b', (new Field())->setType('integer')->setColumn('b'));

        (new MergeIndexes(new AttributeReader()))->run($registry);

        Assert::same($entity->getPrimaryFields()->getNames(), ['a', 'b']);
        Assert::same($registry->getTableSchema($entity)->getPrimaryKeys(), ['a', 'b']);
    }

    public function dropsAUniqueIndexRepeatingTheClassLevelPrimaryKey(): void
    {
        [, $table] = $this->compositeKeyTable($registry = new Registry($this->dbal), CompositeKey::class);
        $table->index(['c']);
        $table->index(['a', 'b'])->unique();
        $table->index(['b', 'a'])->unique();

        (new MergeIndexes(new AttributeReader()))->run($registry);

        Assert::same($table->getPrimaryKeys(), ['a', 'b']);
        Assert::false($table->hasIndex(['a', 'b']));
        // In another order the index is a different key and stays as declared.
        Assert::true($table->hasIndex(['b', 'a']));
        Assert::true($table->index(['b', 'a'])->isUnique());
        Assert::true($table->hasIndex(['c']));
    }

    public function keepsAUniqueIndexOverTheKeyInAnotherOrder(): void
    {
        [, $table] = $this->compositeKeyTable($registry = new Registry($this->dbal), ReversedCompositeKey::class);
        $table->index(['a', 'b'])->unique();

        (new MergeIndexes(new AttributeReader()))->run($registry);

        Assert::same($table->getPrimaryKeys(), ['b', 'a']);
        Assert::true($table->hasIndex(['a', 'b']));
        Assert::true($table->index(['a', 'b'])->isUnique());
    }

    public function keepsTheIndexesThatDoNotRepeatTheClassLevelPrimaryKey(): void
    {
        [, $table] = $this->compositeKeyTable($registry = new Registry($this->dbal), CompositeKey::class);
        $table->index(['a', 'b']);
        $table->index(['a'])->unique();
        $table->index(['b', 'c'])->unique();

        (new MergeIndexes(new AttributeReader()))->run($registry);

        Assert::true($table->hasIndex(['a', 'b']));
        Assert::true($table->index(['a'])->isUnique());
        Assert::true($table->index(['b', 'c'])->isUnique());
    }

    public function dropsAUniqueIndexDeclaredAfterTheKey(): void
    {
        [, $table] = $this->compositeKeyTable($registry = new Registry($this->dbal), KeyWithIndex::class);

        (new MergeIndexes(new AttributeReader()))->run($registry);

        Assert::same($table->getPrimaryKeys(), ['a', 'b']);
        Assert::false($table->hasIndex(['a', 'b']));
    }

    public function keepsAUniqueIndexOverPartOfAWiderKey(): void
    {
        [, $table] = $this->compositeKeyTable($registry = new Registry($this->dbal), CompositeKey::class);
        // A primary-type column joins the declared key.
        $table->primary('id');
        $table->index(['a', 'b'])->unique();

        (new MergeIndexes(new AttributeReader()))->run($registry);

        Assert::same($table->getPrimaryKeys(), ['a', 'b', 'id']);
        Assert::true($table->index(['a', 'b'])->isUnique());
    }

    // The MySQL driver does not support sorted index columns on MariaDB.
    #[ExceptDriver(Driver::MariaDB)]
    public function keepsASortedUniqueIndexOverTheKey(): void
    {
        [, $table] = $this->compositeKeyTable($registry = new Registry($this->dbal), CompositeKey::class);
        $table->index(['a DESC', 'b'])->unique();

        (new MergeIndexes(new AttributeReader()))->run($registry);

        Assert::true($table->hasIndex(['a DESC', 'b']));
        Assert::true($table->index(['a DESC', 'b'])->isUnique());
    }

    public function leavesATableWithAKeyOnTheFields(): void
    {
        // Subject declares no key; the table's key comes from the fields. A missing related class adds none either.
        [$entity, $table] = $this->compositeKeyTable($registry = new Registry($this->dbal), Subject::class);
        $entity->setMapper('Cycle\\Annotated\\Tests\\Fixtures\\Fixtures30\\MissingMapper');
        $table->setPrimaryKeys(['a', 'b']);
        $table->index(['a', 'b'])->unique();

        (new MergeIndexes(new AttributeReader()))->run($registry);

        Assert::true($table->hasIndex(['a', 'b']));
    }

    public function dropsAUniqueIndexRepeatingTheKeyOfAChildClass(): void
    {
        $registry = new Registry($this->dbal);
        $parent = $this->entity($registry, 'subject', Subject::class);
        $registry->registerChildWithoutMerge($parent, (new Entity())->setRole('child')->setClass(ChildWithKey::class));
        $table = $registry->getTableSchema($parent);
        foreach (['a', 'b'] as $name) {
            $parent->getFields()->set($name, (new Field())->setType('integer')->setColumn($name));
            $table->integer($name);
        }
        $table->index(['a', 'b'])->unique();

        (new MergeIndexes(new AttributeReader()))->run($registry);

        Assert::same($table->getPrimaryKeys(), ['a', 'b']);
        Assert::false($table->hasIndex(['a', 'b']));
    }

    /**
     * An entity with the class-level primary key of the given class and the columns `a`, `b` and `c`.
     *
     * @param class-string $class
     *
     * @return array{Entity, AbstractTable}
     */
    private function compositeKeyTable(Registry $registry, string $class): array
    {
        $entity = $this->entity($registry, 'compositeKey', $class);
        $table = $registry->getTableSchema($entity);
        foreach (['a', 'b', 'c'] as $name) {
            $entity->getFields()->set($name, (new Field())->setType('integer')->setColumn($name));
            $table->integer($name);
        }

        return [$entity, $table];
    }

    /**
     * @param class-string $class
     */
    private function entity(Registry $registry, string $role, string $class): Entity
    {
        $entity = (new Entity())->setRole($role)->setClass($class);
        $registry->register($entity);
        $registry->linkTable($entity, null, $role);

        return $entity;
    }
}
