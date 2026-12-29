<?php

declare(strict_types=1);

namespace Cycle\Annotated;

use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Exception\AnnotationException;
use Cycle\Database\Schema\AbstractIndex;
use Cycle\Database\Schema\AbstractTable;
use Cycle\Schema\Definition\Entity;
use Cycle\Schema\GeneratorInterface;
use Cycle\Schema\Registry;
use Doctrine\Common\Annotations\Reader as DoctrineReader;
use Spiral\Attributes\ReaderInterface;

/**
 * Copy index definitions from Mapper/Repository to Entity.
 */
final class MergeIndexes implements GeneratorInterface
{
    private readonly ReaderInterface $reader;

    public function __construct(DoctrineReader|ReaderInterface|null $reader = null)
    {
        $this->reader = ReaderFactory::create($reader);
    }

    #[\Override]
    public function run(Registry $registry): Registry
    {
        /** @var array<int, AbstractTable> $keyedTables Tables that got a class-level primary key. */
        $keyedTables = [];
        foreach ($registry as $e) {
            if ($e->getClass() === null || !$registry->hasTable($e)) {
                continue;
            }

            // the entity class, then the table declarations of its related classes
            $table = $registry->getTableSchema($e);
            foreach ([$e->getClass(), $e->getMapper(), $e->getRepository(), $e->getSource(), $e->getScope()] as $class) {
                $this->render($table, $e, $class) and $keyedTables[\spl_object_id($table)] = $table;
            }

            foreach ($registry->getChildren($e) as $child) {
                $role = $child->getRole();
                \assert($role !== null);
                if (!$child->isChildOfSingleTableInheritance() && $registry->hasEntity($role)) {
                    $tableSchema = $registry->getTableSchema($child);
                } else {
                    $tableSchema = $registry->getTableSchema($e);
                }
                $this->render($tableSchema, $e, $child->getClass())
                    and $keyedTables[\spl_object_id($tableSchema)] = $tableSchema;
            }
        }

        // After every render, so indexes declared after the key are seen and the key is complete.
        foreach ($keyedTables as $table) {
            $this->dropPrimaryKeyDuplicates($table);
        }

        return $registry;
    }

    /**
     * @param Entity<*> $entity
     * @param Table\Index[] $indexes
     */
    public function renderIndexes(AbstractTable $table, Entity $entity, array $indexes): void
    {
        foreach ($indexes as $index) {
            if ($index->getColumns() === []) {
                throw new AnnotationException(
                    "Invalid index definition for `{$entity->getRole()}`. Column list can't be empty.",
                );
            }

            $columns = $this->mapColumns($entity, $index->getColumns());

            if ($index instanceof Table\PrimaryKey) {
                $table->setPrimaryKeys($columns);
                $entity->setPrimaryColumns($index->getColumns());
            } else {
                $indexSchema = $table->index($columns);
                $indexSchema->unique($index->isUnique());

                if (($idx = $index->getIndex()) !== null) {
                    $indexSchema->setName($idx);
                }
            }
        }
    }

    /**
     * @param Entity<*> $entity
     * @param non-empty-string[] $columns
     *
     * @return string[]
     */
    protected function mapColumns(Entity $entity, array $columns): array
    {
        $result = [];

        foreach ($columns as $expression) {
            /**
             * @var string $column
             * @var 'ASC'|'DESC'|null $order
             */
            [$column, $order] = AbstractIndex::parseColumn($expression);

            $mappedName = $entity->getFields()->has($column)
                ? $entity->getFields()->get($column)->getColumn()
                : $column;

            // Re-construct `column ORDER` with mapped column name
            $result[] = $order ? "$mappedName $order" : $mappedName;
        }

        return $result;
    }

    /**
     * The generators before this one did not see a class-level primary key and may have declared a unique index
     * over its columns, in its order. Oracle rejects that second unique key. In another order the index stays:
     * Oracle accepts it, and MySQL 8.4 needs a unique key in the order of a foreign key that references it.
     * Only a class-level key is handled: generators see a key declared on the fields and do not repeat it.
     */
    private function dropPrimaryKeyDuplicates(AbstractTable $table): void
    {
        $primaryKeys = $table->getPrimaryKeys();
        foreach ($table->getIndexes() as $index) {
            if ($index->isUnique() && $index->getColumnsWithSort() === $primaryKeys) {
                $table->dropIndex($primaryKeys);
            }
        }
    }

    /**
     * @param Entity<*> $entity
     * @param class-string|null $class
     *
     * @return bool Whether the class declares a primary key.
     */
    private function render(AbstractTable $table, Entity $entity, ?string $class): bool
    {
        if ($class === null) {
            return false;
        }

        try {
            $reflection = new \ReflectionClass($class);
        } catch (\ReflectionException $e) {
            return false;
        }

        try {
            /** @var Table|null $tableMeta */
            $tableMeta = $this->reader->firstClassMetadata($reflection, Table::class);
            /** @var Table\PrimaryKey|null $primaryKey */
            $primaryKey = $tableMeta
                ? $tableMeta->getPrimary()
                : $this->reader->firstClassMetadata($reflection, Table\PrimaryKey::class);

            /** @var Table\Index[] $indexMeta */
            $indexMeta = $this->reader->getClassMetadata($reflection, Table\Index::class);
        } catch (\Exception $e) {
            throw new AnnotationException($e->getMessage(), (int) $e->getCode(), $e);
        }

        $indexes = $tableMeta === null ? [] : $tableMeta->getIndexes();

        if ($primaryKey !== null) {
            $indexes[] = $primaryKey;
        }

        foreach ($indexMeta as $index) {
            $indexes[] = $index;
        }

        $this->renderIndexes($table, $entity, $indexes);

        return $primaryKey !== null;
    }
}
