<?php

namespace MacropaySolutions\Kernel\Queue;

use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Contracts\Database\ModelIdentifier;
use MacropaySolutions\Kernel\Contracts\Queue\QueueableCollection;
use MacropaySolutions\Kernel\Contracts\Queue\QueueableEntity;
use MacropaySolutions\Kernel\Database\Obvious\Collection as ObviousCollection;
use MacropaySolutions\Kernel\Database\Obvious\Model;
use MacropaySolutions\Kernel\Database\Obvious\Relations\Concerns\AsPivot;
use MacropaySolutions\Kernel\Database\Obvious\Relations\Pivot;
use MacropaySolutions\Kernel\Encryption\MissingAppKeyException;

trait SerializesAndRestoresModelIdentifiers
{
    /**
     * Get the property value prepared for serialization.
     *
     * @param mixed $value
     * @param bool $withRelations
     * @return mixed
     */
    protected function getSerializedPropertyValue($value, $withRelations = true)
    {
        if ($value instanceof QueueableCollection) {
            return $this->signModelIdentifier((new ModelIdentifier(
                $value->getQueueableClass(),
                $value->getQueueableIds(),
                $withRelations ? $value->getQueueableRelations() : [],
                $value->getQueueableConnection()
            ))->useCollectionClass(
                ($collectionClass = get_class($value)) !== ObviousCollection::class
                    ? $collectionClass
                    : null
            ));
        }

        if ($value instanceof QueueableEntity) {
            return $this->signModelIdentifier(new ModelIdentifier(
                get_class($value),
                $value->getQueueableId(),
                $withRelations ? $value->getQueueableRelations() : [],
                $value->getQueueableConnection()
            ));
        }

        return $value;
    }

    /**
     * Get the restored property value after deserialization.
     *
     * @param mixed $value
     * @return mixed
     */
    protected function getRestoredPropertyValue($value)
    {
        if (\is_array($value) && ($value['self'] ?? null) === ModelIdentifier::class) {
            $class = $value['class'] ?? null;

            if (
                // an empty collection has no class
                !(\is_string($class) || (null === $class && [] === ($value['id'] ?? null)))
                || !isset($value['id'])
                || !\is_array($relations = $value['relations'] ?? [])
                // a client array with the same keys (a request body passed to a job) is not an identifier
                || !$this->hasValidModelIdentifierSignature($value, $class, $relations)
            ) {
                return $value;
            }

            $value = (new ModelIdentifier(
                $class,
                $value['id'],
                $relations,
                $value['connection'] ?? null
            ))->useCollectionClass($value['collectionClass'] ?? null);
        }

        if (
            !$value instanceof ModelIdentifier
            // only models are queried and only collections are instantiated; no class only for an empty collection
            || (
                '' === (string)$value->class
                    ? [] !== $value->id
                    : !\is_subclass_of($value->class, Model::class)
            )
            || (null !== $value->collectionClass && !\is_a($value->collectionClass, ObviousCollection::class, true))
        ) {
            return $value;
        }

        return is_array($value->id)
            ? $this->restoreCollection($value)
            : $this->restoreModel($value);
    }

    /**
     * A JSON payload is decoded to arrays: the identifiers are signed with the app key, so a client array with the
     * same keys cannot restore any model or instantiate any class.
     */
    protected function signModelIdentifier(ModelIdentifier $identifier): ModelIdentifier
    {
        // without a key anyone could sign: a model is not queued rather than queued forgeable
        $key = $this->getModelIdentifierKeys()[0] ?? throw new MissingAppKeyException();

        $identifier->signature = $this->getModelIdentifierSignature(
            [
                $identifier->class,
                $identifier->id,
                $identifier->relations,
                $identifier->connection,
                $identifier->collectionClass,
            ],
            $key
        );

        return $identifier;
    }

    /**
     * A job queued before the app key changed is signed with a previous key.
     */
    protected function hasValidModelIdentifierSignature(array $value, ?string $class, array $relations): bool
    {
        if (!\is_string($signature = $value['signature'] ?? null)) {
            return false;
        }

        $data = [$class, $value['id'], $relations, $value['connection'] ?? null, $value['collectionClass'] ?? null];

        foreach ($this->getModelIdentifierKeys() as $key) {
            if (\hash_equals($this->getModelIdentifierSignature($data, $key), $signature)) {
                return true;
            }
        }

        return false;
    }

    protected function getModelIdentifierSignature(array $data, string $key): string
    {
        return \hash_hmac('sha256', \json_encode($data, \JSON_THROW_ON_ERROR), $key);
    }

    /**
     * The current key first, then the previous ones; none when no key is set (an empty key would sign for anyone).
     */
    protected function getModelIdentifierKeys(): array
    {
        $container = Container::getInstance();
        $keys = null;

        // has(): the encrypter is a lazy binding until something resolves it, so bound() differed between processes
        if ($container->has('encrypter')) {
            try {
                $keys = (array)$container->make('encrypter')->getKey(true);
            } catch (MissingAppKeyException) {
                $keys = [];
            }
        }

        if (null === $keys && $container->bound('config')) {
            $keys = [$container->make('config')->get('app.key')];
        }

        return \is_array($keys) ? \array_values(
            \array_filter($keys, static fn(mixed $key): bool => \is_string($key) && '' !== $key)
        ) : [];
    }

    /**
     * Restore a queueable collection instance.
     *
     * @param \MacropaySolutions\Kernel\Contracts\Database\ModelIdentifier $value
     * @return \MacropaySolutions\Kernel\Database\Obvious\Collection
     */
    protected function restoreCollection($value)
    {
        if (!$value->class || count($value->id) === 0) {
            return !is_null($value->collectionClass ?? null)
                ? new $value->collectionClass()
                : new ObviousCollection();
        }

        $collection = $this->getQueryForModelRestoration(
            (new $value->class())->setConnection($value->connection),
            $value->id
        )->useWritePdo()->get();

        if (
            is_a($value->class, Pivot::class, true) ||
            in_array(AsPivot::class, class_uses($value->class))
        ) {
            return $collection;
        }

        $collection = $collection->keyBy(static fn($model) => $model->getKey());

        $collectionClass = get_class($collection);

        return new $collectionClass(
            collect($value->id)->map(function ($id) use ($collection) {
                return $collection[$id] ?? null;
            })->filter()
        );
    }

    /**
     * Restore the model from the model identifier instance.
     *
     * @param \MacropaySolutions\Kernel\Contracts\Database\ModelIdentifier $value
     * @return \MacropaySolutions\Kernel\Database\Obvious\Model
     */
    public function restoreModel($value)
    {
        return $this->getQueryForModelRestoration(
            (new $value->class())->setConnection($value->connection),
            $value->id
        // loadMissing: the relations in the model's $with are already eager loaded by the query
        )->useWritePdo()->firstOrFail()->loadMissing($value->relations ?? []);
    }

    /**
     * Get the query for model restoration.
     *
     * @param \MacropaySolutions\Kernel\Database\Obvious\Model $model
     * @param array|int $ids
     * @return \MacropaySolutions\Kernel\Database\Obvious\Builder
     */
    protected function getQueryForModelRestoration($model, $ids)
    {
        return $model->newQueryForRestoration(!\is_array($ids) ? [$ids] : $ids);
    }
}
