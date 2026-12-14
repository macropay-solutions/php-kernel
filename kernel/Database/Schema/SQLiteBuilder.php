<?php

namespace MacropaySolutions\Kernel\Database\Schema;

use MacropaySolutions\Kernel\Database\QueryException;

class SQLiteBuilder extends Builder
{
    use \MacropaySolutions\Framework\Traitables\MacropaySolutionsKernelDatabaseSchemaSQLiteBuilder;

    /**
     * Create a database in the schema.
     *
     * @param string $name
     * @return bool
     */
    public function createDatabase($name)
    {
        return \app('files')->put($name, '') !== false;
    }

    /**
     * Drop a database from the schema if the database exists.
     *
     * @param string $name
     * @return bool
     */
    public function dropDatabaseIfExists($name)
    {
        return \app('files')->exists($name)
            ? \app('files')->delete($name)
            : true;
    }

    /**
     * Get the tables for the database.
     *
     * @param bool $withSize
     * @return array
     */
    public function getTables($withSize = true)
    {
        if ($withSize) {
            try {
                $withSize = $this->connection->scalar($this->grammar->compileDbstatExists());
            } catch (QueryException $e) {
                $withSize = false;
            }
        }

        return $this->connection->getPostProcessor()->processTables(
            $this->connection->selectFromWriteConnection($this->grammar->compileTables($withSize))
        );
    }

    /**
     * Get all the table names for the database.
     *
     * @return array
     * @deprecated Will be removed in a future Kernel version.
     *
     */
    public function getAllTables()
    {
        return $this->connection->select(
            $this->grammar->compileGetAllTables()
        );
    }

    /**
     * Get all the view names for the database.
     *
     * @return array
     * @deprecated Will be removed in a future Kernel version.
     *
     */
    public function getAllViews()
    {
        return $this->connection->select(
            $this->grammar->compileGetAllViews()
        );
    }

    /**
     * Drop all tables from the database.
     *
     * @return void
     */
    public function dropAllTables()
    {
        if ($this->connection->getDatabaseName() !== ':memory:') {
            $this->refreshDatabaseFile();

            return;
        }

        $this->connection->select($this->grammar->compileEnableWriteableSchema());

        $this->connection->select($this->grammar->compileDropAllTables());

        $this->connection->select($this->grammar->compileDisableWriteableSchema());

        $this->connection->select($this->grammar->compileRebuild());
    }

    /**
     * Drop all views from the database.
     *
     * @return void
     */
    public function dropAllViews()
    {
        $this->connection->select($this->grammar->compileEnableWriteableSchema());

        $this->connection->select($this->grammar->compileDropAllViews());

        $this->connection->select($this->grammar->compileDisableWriteableSchema());

        $this->connection->select($this->grammar->compileRebuild());
    }

    /**
     * Empty the database file.
     *
     * @return void
     */
    public function refreshDatabaseFile()
    {
        file_put_contents($this->connection->getDatabaseName(), '');
    }

    /**
     * Doctrine DBAL changes, drops and renames columns by dropping and recreating the table, one statement after
     * another: those run all or nothing, without deleting the rows that reference the table
     *
     * @throws \RuntimeException|\Throwable
     */
    protected function build(Blueprint $blueprint)
    {
        if ($this->connection->pretending() || !$this->rebuildsTableThroughDoctrine($blueprint)) {
            parent::build($blueprint);

            return;
        }

        // the write connection is the one the rebuild runs on
        $foreignKeys = 1 === (int)$this->connection->scalar('pragma foreign_keys', useReadPdo: false);

        if (
            $foreignKeys
            && (0 < $this->connection->transactionLevel() || $this->connection->getPdo()->inTransaction())
        ) {
            // the pragma is ignored inside a transaction and dropping the table would delete its child rows
            throw new \RuntimeException(
                'Changing columns of the SQLite table "' . $blueprint->getTable()
                . '" cannot run inside a transaction while foreign keys are enabled.'
            );
        }

        $violations = [];

        if ($foreignKeys) {
            $violations = $this->countForeignKeyViolations();
            $this->disableForeignKeyConstraints();
        }

        try {
            $this->connection->transaction(function () use ($blueprint, $foreignKeys, $violations): void {
                parent::build($blueprint);

                if (!$foreignKeys) {
                    return;
                }

                // only the violations the rebuild adds: older ones elsewhere must not block it
                foreach ($this->countForeignKeyViolations() as $key => $count) {
                    if ($count > ($violations[$key] ?? 0)) {
                        throw new \RuntimeException('The rebuilt SQLite table breaks foreign key constraints.');
                    }
                }
            });
        } finally {
            if ($foreignKeys) {
                $this->enableForeignKeyConstraints();
            }
        }
    }

    /**
     * Foreign key and the values a row references => count of the rows breaking it. Both are told by columns and
     * values: the ids of the rows and of the foreign keys of a rebuilt table can change
     */
    protected function countForeignKeyViolations(): array
    {
        $counts = [];
        $definitions = [];

        foreach ($this->connection->select('pragma foreign_key_check', useReadPdo: false) as $violation) {
            $definitions[$violation->table] ??= $this->describeForeignKeys($violation->table);
            $foreignKey = $definitions[$violation->table][$violation->fkid] ?? null;

            if (null === $foreignKey) {
                $key = $violation->table . ' ' . $violation->fkid . ' ' . $violation->rowid;
                $counts[$key] = ($counts[$key] ?? 0) + 1;

                continue;
            }

            $values = null === $violation->rowid ? null : $this->connection->selectOne(
                'select ' . \implode(', ', \array_map($this->quoteIdentifier(...), $foreignKey['from']))
                . ' from ' . $this->quoteIdentifier($violation->table) . ' where rowid = ?',
                [$violation->rowid],
                false
            );
            $values = \array_values((array)$values);
            // binary values cannot be encoded as JSON
            $key = $foreignKey['name'] . ' ' . (\json_encode($values) ?: \serialize($values));
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Foreign key id => name ("child (columns) parent (columns)") and child columns
     */
    protected function describeForeignKeys(string $table): array
    {
        $columns = [];

        foreach (
            $this->connection->select(
                'select "id", "seq", "table", "from", "to" from pragma_foreign_key_list(?) order by "id", "seq"',
                [$table],
                false
            ) as $column
        ) {
            $columns[$column->id]['parent'] = $column->table;
            $columns[$column->id]['from'][] = $column->from;
            $columns[$column->id]['to'][] = $column->to;
        }

        return \array_map(
            static fn(array $foreignKey): array => [
                'name' => $table . ' (' . \implode(', ', $foreignKey['from']) . ') '
                    . $foreignKey['parent'] . ' (' . \implode(', ', $foreignKey['to']) . ')',
                'from' => $foreignKey['from'],
            ],
            $columns
        );
    }

    /**
     * The names come from SQLite itself, already prefixed
     */
    protected function quoteIdentifier(string $name): string
    {
        return '"' . \str_replace('"', '""', $name) . '"';
    }

    protected function rebuildsTableThroughDoctrine(Blueprint $blueprint): bool
    {
        if ($blueprint->creating() || !$this->connection->isDoctrineAvailable()) {
            return false;
        }

        // SQLite has no native column change, so it goes through Doctrine DBAL even with native operations on
        if ([] !== $blueprint->getChangedColumns()) {
            return true;
        }

        if ($this->connection->usingNativeSchemaOperations()) {
            return false;
        }

        $names = ['dropColumn', 'renameColumn'];

        foreach ($blueprint->getCommands() as $command) {
            if (\in_array($command->get('name'), $names, true)) {
                return true;
            }
        }

        return false;
    }
}
