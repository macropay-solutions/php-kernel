<?php

namespace MacropaySolutions\Kernel\Database\Obvious\Concerns;

trait GuardsAttributes
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected array $fillable = [];

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array<string>
     */
    protected array $guarded = ['*'];

    /**
     * Indicates if all mass assignment is enabled.
     */
    protected static bool $unguarded = false;

    /**
     * The actual columns that exist on the database and can be guarded.
     *
     * @var array<class-string,list<string>>
    */
    protected static array $guardableColumns = [];

    /**
     * The snake mutator keys of the guarded attributes, per model.
     */
    private static array $normalizedGuardedCache = [];

    /**
     * Get the fillable attributes for the model.
     *
     * @return array<string>
     */
    public function getFillable(): array
    {
        return $this->fillable;
    }

    /**
     * Set the fillable attributes for the model.
     *
     * @param array<int, string> $fillable
     */
    public function fillable(array $fillable): static
    {
        $this->fillable = $fillable;

        return $this;
    }

    /**
     * Merge new fillable attributes with existing fillable attributes on the model.
     *
     * @param array<int, string> $fillable
     */
    public function mergeFillable(array $fillable): static
    {
        $this->fillable = array_values(array_unique(array_merge($this->fillable, $fillable)));

        return $this;
    }

    /**
     * Get the guarded attributes for the model.
     *
     * @return array<string>
     */
    public function getGuarded(): array
    {
        return self::$unguarded === true
            ? []
            : $this->guarded;
    }

    /**
     * Set the guarded attributes for the model.
     *
     * @param array<string> $guarded
     */
    public function guard(array $guarded): static
    {
        $this->guarded = $guarded;

        return $this;
    }

    /**
     * Merge new guarded attributes with existing guarded attributes on the model.
     *
     * @param array<string> $guarded
     */
    public function mergeGuarded(array $guarded): static
    {
        $this->guarded = array_values(array_unique(array_merge($this->guarded, $guarded)));

        return $this;
    }

    /**
     * Disable all mass assignable restrictions.
     */
    public static function unguard(bool $state = true): void
    {
        static::$unguarded = $state;
    }

    /**
     * Enable the mass assignment restrictions.
     */
    public static function reguard(): void
    {
        static::$unguarded = false;
    }

    /**
     * Determine if the current state is "unguarded".
     */
    public static function isUnguarded(): bool
    {
        return static::$unguarded;
    }

    /**
     * Run the given callable while being unguarded.
     */
    public static function unguarded(callable $callback): mixed
    {
        if (static::$unguarded) {
            return $callback();
        }

        static::unguard();

        try {
            return $callback();
        } finally {
            static::reguard();
        }
    }

    /**
     * Determine if the given attribute may be mass assigned.
     */
    public function isFillable(string $key): bool
    {
        if (static::$unguarded) {
            return true;
        }

        // If the key is in the "fillable" array, we can of course assume that it's
        // a fillable attribute. Otherwise, we will check the guarded array when
        // we need to determine if the attribute is black-listed on the model.
        if (in_array($key, $this->getFillable())) {
            return true;
        }

        // If the attribute is explicitly listed in the "guarded" array then we can
        // return false immediately. This means this attribute is definitely not
        // fillable and there is no point in going any further in this method.
        if ($this->isGuarded($key)) {
            return false;
        }

        return [] === $this->getFillable() &&
            !str_contains($key, '.') &&
            !str_starts_with($key, '_');
    }

    /**
     * Determine if the given key is guarded.
     */
    public function isGuarded(string $key): bool
    {
        if ([] === ($guarded = $this->getGuarded())) {
            return false;
        }

        return $guarded == ['*'] ||
            $this->isKeyInGuarded($key, $guarded) ||
            (\str_contains($key, '->') && $this->isKeyInGuarded(\strstr($key, '->', true), $guarded)) ||
            !$this->isGuardableColumn($key);
    }

    protected function isKeyInGuarded(string $key, array $guarded): bool
    {
        return [] !== (\preg_grep('/^' . \preg_quote($key, '/') . '$/i', $guarded) ?: []) ||
            $this->isGuardedUnderAnotherSpelling($key, $guarded);
    }

    /**
     * Determine if the key reaches the mutator of a guarded attribute.
     */
    protected function isGuardedUnderAnotherSpelling(string $key, array $guarded): bool
    {
        // without snake attributes only the first letter changes: the case-insensitive check above covers it
        if (!static::$snakeAttributes) {
            return false;
        }

        // the mutators are found by the snake name: "isAdmin" reached the one of "is_admin"
        $cache = &self::$normalizedGuardedCache[static::class];

        if (($cache['guarded'] ?? null) !== $guarded) {
            $cache = ['guarded' => $guarded, 'keys' => [], 'results' => []];

            foreach ($guarded as $attribute) {
                $cache['keys'][self::getNormalizedMutatorKey((string)$attribute)] = true;
            }
        }

        return $cache['results'][$key] ??= isset($cache['keys'][self::getNormalizedMutatorKey($key)]);
    }

    /**
     * Determine if the given column is a valid, guardable column.
     */
    protected function isGuardableColumn(string $key): bool
    {
        if (!isset(static::$guardableColumns[static::class])) {
            $columns = $this->getConnection()
                ->getSchemaBuilder()
                ->getColumnListing($this->getTable());

            if ([] === $columns) {
                return true;
            }

            static::$guardableColumns[static::class] = $columns;
        }

        return \in_array($key, static::$guardableColumns[static::class], true);
    }

    /**
     * Determine if the model is totally guarded.
     */
    public function totallyGuarded(): bool
    {
        return [] === $this->getFillable() && $this->getGuarded() == ['*'];
    }

    /**
     * Get the fillable attributes of a given array.
     */
    protected function fillableFromArray(array $attributes): array
    {
        if ([] !== $this->getFillable() && !static::$unguarded) {
            return array_intersect_key($attributes, array_flip($this->getFillable()));
        }

        return $attributes;
    }
}
