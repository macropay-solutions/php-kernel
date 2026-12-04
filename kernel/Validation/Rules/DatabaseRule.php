<?php

namespace MacropaySolutions\Kernel\Validation\Rules;

use BackedEnum;
use Closure;
use MacropaySolutions\Kernel\Contracts\Support\Arrayable;
use MacropaySolutions\Kernel\Database\Obvious\Model;

trait DatabaseRule
{
    /**
     * The table to run the query against.
     *
     * @var string
     */
    protected $table;

    /**
     * The column to check on.
     *
     * @var string
     */
    protected $column;

    /**
     * The extra where clauses for the query.
     *
     * @var array
     */
    protected $wheres = [];

    /**
     * The array of custom query callbacks.
     *
     * @var array
     */
    protected $using = [];

    /**
     * Create a new rule instance.
     *
     * @param string $table
     * @param string $column
     * @return void
     */
    public function __construct($table, $column = 'NULL')
    {
        $this->column = $column;

        $this->table = $this->resolveTableName($table);
    }

    /**
     * Resolves the name of the table from the given string.
     *
     * @param string $table
     * @return string
     */
    public function resolveTableName($table)
    {
        if (!str_contains($table, '\\') || !class_exists($table)) {
            return $table;
        }

        if (is_subclass_of($table, Model::class)) {
            $model = new $table();

            if (str_contains($model->getTable(), '.')) {
                return $table;
            }

            return implode('.', array_map(function (string $part) {
                return trim($part, '.');
            }, array_filter([$model->getConnectionName(), $model->getTable()])));
        }

        return $table;
    }

    /**
     * Set a "where" constraint on the query.
     *
     * @param \Closure|string $column
     * @param \MacropaySolutions\Kernel\Contracts\Support\Arrayable|\BackedEnum|\Closure|array|string|int|bool|null $value
     * @return $this
     */
    public function where($column, $value = null)
    {
        if ($value instanceof Arrayable || is_array($value)) {
            return $this->whereIn($column, $value);
        }

        if ($column instanceof Closure) {
            return $this->using($column);
        }

        if (is_null($value)) {
            return $this->whereNull($column);
        }

        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        // false would be formatted as an empty string
        if (false === $value) {
            $value = 0;
        }

        // the operator is kept apart: a "NULL", "NOT_NULL" or "!..." value is compared as a literal
        $this->wheres[] = ['column' => $column, 'operator' => '=', 'value' => $value];

        return $this;
    }

    /**
     * Set a "where not" constraint on the query.
     *
     * @param string $column
     * @param \MacropaySolutions\Kernel\Contracts\Support\Arrayable|\BackedEnum|array|string $value
     * @return $this
     */
    public function whereNot($column, $value)
    {
        if ($value instanceof Arrayable || is_array($value)) {
            return $this->whereNotIn($column, $value);
        }

        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        // false would be formatted as an empty string
        if (false === $value) {
            $value = 0;
        }

        $this->wheres[] = ['column' => $column, 'operator' => '!=', 'value' => $value];

        return $this;
    }

    /**
     * Set a "where null" constraint on the query.
     *
     * @param string $column
     * @return $this
     */
    public function whereNull($column)
    {
        $this->wheres[] = ['column' => $column, 'operator' => 'NULL', 'value' => null];

        return $this;
    }

    /**
     * Set a "where not null" constraint on the query.
     *
     * @param string $column
     * @return $this
     */
    public function whereNotNull($column)
    {
        $this->wheres[] = ['column' => $column, 'operator' => 'NOT_NULL', 'value' => null];

        return $this;
    }

    /**
     * Set a "where in" constraint on the query.
     *
     * @param string $column
     * @param \MacropaySolutions\Kernel\Contracts\Support\Arrayable|\BackedEnum|array $values
     * @return $this
     */
    public function whereIn($column, $values)
    {
        return $this->where(function ($query) use ($column, $values) {
            $query->whereIn($column, $values);
        });
    }

    /**
     * Set a "where not in" constraint on the query.
     *
     * @param string $column
     * @param \MacropaySolutions\Kernel\Contracts\Support\Arrayable|\BackedEnum|array $values
     * @return $this
     */
    public function whereNotIn($column, $values)
    {
        return $this->where(function ($query) use ($column, $values) {
            $query->whereNotIn($column, $values);
        });
    }

    /**
     * Ignore soft deleted models during the existence check.
     *
     * @param string $deletedAtColumn
     * @return $this
     */
    public function withoutTrashed($deletedAtColumn = 'deleted_at')
    {
        $this->whereNull($deletedAtColumn);

        return $this;
    }

    /**
     * Only include soft deleted models during the existence check.
     *
     * @param string $deletedAtColumn
     * @return $this
     */
    public function onlyTrashed($deletedAtColumn = 'deleted_at')
    {
        $this->whereNotNull($deletedAtColumn);

        return $this;
    }

    /**
     * Register a custom query callback.
     *
     * @param \Closure $callback
     * @return $this
     */
    public function using(Closure $callback)
    {
        $this->using[] = $callback;

        return $this;
    }

    /**
     * Get the custom query callbacks for the rule.
     *
     * @return array
     */
    public function queryCallbacks()
    {
        return $this->using;
    }

    /**
     * Format the where clauses.
     *
     * @return string
     */
    protected function formatWheres()
    {
        return collect($this->wheres)->map(function ($where) {
            $value = match ($where['operator']) {
                '=' => (string)$where['value'],
                '!=' => '!' . $where['value'],
                default => $where['operator'],
            };

            return $where['column'] . ',' . '"' . \str_replace('"', '""', $value) . '"';
        })->implode(',');
    }

    /**
     * Get the target database table.
     */
    public function getTable(): string
    {
        return $this->table;
    }

    /**
     * Get the target database column.
     */
    public function getColumn(): string
    {
        return $this->column;
    }

    /**
     * Get the array of extra custom where clauses.
     */
    public function getWheres(): array
    {
        return $this->wheres;
    }
}
