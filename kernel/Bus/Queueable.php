<?php

namespace MacropaySolutions\Kernel\Bus;

use Closure;
use MacropaySolutions\Kernel\Cache\Repository as CacheRepository;
use MacropaySolutions\Kernel\Contracts\Queue\StorableCallable;
use MacropaySolutions\Kernel\Queue\CallQueuedCallable;
use MacropaySolutions\Kernel\Queue\UniqueCallQueuedCallable;
use MacropaySolutions\Kernel\Queue\UniqueUntilProcessingCallQueuedCallable;
use MacropaySolutions\Kernel\Support\Arr;
use MacropaySolutions\Kernel\Support\Carbon;

/**
 * DO NOT ADD PROPERTY HOOKS IN THIS CLASS TO ALLOW OBJECT RECONSTRUCTION AFTER DESERIALIZATION!
 */
trait Queueable
{
    /**
     * The name of the connection the job should be sent to.
     *
     * @var string|null
     */
    public $connection;

    /**
     * The name of the queue the job should be sent to.
     *
     * @var string|null
     */
    public $queue;

    /**
     * The job "group" the job should be sent to.
     */
    public ?string $messageGroup = null;

    /**
     * The SQS FIFO Message Deduplication ID.
     */
    public ?string $deduplicationId = null;

    /**
     * The name of the connection the chain should be sent to.
     *
     * @var string|null
     */
    public $chainConnection;

    /**
     * The name of the queue the chain should be sent to.
     *
     * @var string|null
     */
    public $chainQueue;

    /**
     * The callbacks to be executed on chain failure.
     *
     * @var array|null
     */
    public $chainCatchCallbacks;

    /**
     * The number of seconds before the job should be made available.
     *
     * @var \DateTimeInterface|\DateInterval|array|int|null
     */
    public $delay;

    /**
     * Indicates whether the job should be dispatched after all database transactions have committed.
     *
     * @var bool|null
     */
    public $afterCommit;

    /**
     * The jobs that should run if this job is successful.
     *
     * @var array
     */
    public $chained = [];

    /**
     * Set the desired connection for the job.
     *
     * @param string|null $connection
     * @return $this
     */
    public function onConnection($connection)
    {
        $this->connection = $connection;

        return $this;
    }

    /**
     * Set the desired queue for the job.
     *
     * @param string|null $queue
     * @return $this
     */
    public function onQueue($queue)
    {
        $this->queue = $queue;

        return $this;
    }

    /**
     * Set the desired job "group".
     *
     * This feature is only supported by some queues, such as Amazon SQS.
     */
    public function onGroup(\UnitEnum|string $group): static
    {
        $this->messageGroup = match (true) {
            $group instanceof \BackedEnum => $group->value,
            $group instanceof \UnitEnum => $group->name,

            default => $group,
        };

        return $this;
    }

    /**
     * Set the desired deduplication ID.
     *
     * This feature is only supported by some queues, such as Amazon SQS FIFO.
     */
    public function withDeduplicationId(string $deduplicationId): static
    {
        $this->deduplicationId = $deduplicationId;

        return $this;
    }

    /**
     * Set the desired connection for the chain.
     *
     * @param string|null $connection
     * @return $this
     */
    public function allOnConnection($connection)
    {
        $this->chainConnection = $connection;
        $this->connection = $connection;

        return $this;
    }

    /**
     * Set the desired queue for the chain.
     *
     * @param string|null $queue
     * @return $this
     */
    public function allOnQueue($queue)
    {
        $this->chainQueue = $queue;
        $this->queue = $queue;

        return $this;
    }

    /**
     * Set the desired delay in seconds for the job.
     *
     * @param \DateTimeInterface|\DateInterval|array|int|null $delay
     * @return $this
     */
    public function delay($delay)
    {
        $this->delay = $delay;

        return $this;
    }

    /**
     * Indicate that the job should be dispatched after all database transactions have committed.
     *
     * @return $this
     */
    public function afterCommit()
    {
        $this->afterCommit = true;

        return $this;
    }

    /**
     * Indicate that the job should not wait until database transactions have been committed before dispatching.
     *
     * @return $this
     */
    public function beforeCommit()
    {
        $this->afterCommit = false;

        return $this;
    }

    /**
     * Set the jobs that should run if this job is successful.
     *
     * @param array $chain
     * @return $this
     */
    public function chain($chain)
    {
        $this->chained = collect($chain)->map(function ($job) {
            return $this->serializeJob($job);
        })->all();

        return $this;
    }

    /**
     * Prepend a job to the current chain so that it is run after the currently running job.
     *
     * @param mixed $job
     * @return $this
     */
    public function prependToChain($job)
    {
        $job = match (true) {
            $job instanceof PendingBatch => new ChainedBatch($job),
            default => $job,
        };

        $this->chained = Arr::prepend($this->chained, $this->serializeJob($job));

        return $this;
    }

    /**
     * Append a job to the end of the current chain.
     *
     * @param mixed $job
     * @return $this
     */
    public function appendToChain($job)
    {
        $job = match (true) {
            $job instanceof PendingBatch => new ChainedBatch($job),
            default => $job,
        };

        $this->chained = array_merge($this->chained, [$this->serializeJob($job)]);

        return $this;
    }

    /**
     * Serialize a job for queuing.
     *
     * @param mixed $job
     * @return string
     *
     * @throws \RuntimeException
     */
    protected function serializeJob($job)
    {
        if ($job instanceof Closure) {
            throw new \RuntimeException('Closure serialization forbidden.');
        }

        if ($job instanceof StorableCallable) {
            $job = $job->toStorableCallable();
        }

        if (\is_array($job)) {
            $job = \MacropaySolutions\Kernel\Queue\CallQueuedCallable::create($job);
        }

        if (!$job instanceof \MacropaySolutions\Kernel\Queue\CallQueuedCallable) {
            throw new \RuntimeException(
                'Strict Queue Mode: Chained jobs must be array callables. Got: ' .
                    (\is_object($job) ? $job::class : \gettype($job))
            );
        }

        return \json_encode(self::chainedJobData($job), \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }

    protected static function chainedJobData(CallQueuedCallable $job): array
    {
        $data = \array_filter(
            \array_diff_key(
                (static fn(object $job): array => \get_object_vars($job))->bindTo(null, null)($job),
                \array_flip(['job', 'chained', 'chainConnection', 'chainQueue', 'chainCatchCallbacks'])
            ),
            static fn(mixed $value): bool => null !== $value
        );
        $data['class'] = $job::class;

        if (isset($data['delay'])) {
            $data['delay'] = match (true) {
                $data['delay'] instanceof \DateTimeInterface => 'datetime:' . $data['delay']->format('c'),
                $data['delay'] instanceof \DateInterval =>
                    'dateinterval:' . $data['delay']->format('P%yY%mM%dDT%hH%iM%sS'),
                default => $data['delay'],
            };
        }

        if ($job instanceof UniqueCallQueuedCallable || $job instanceof UniqueUntilProcessingCallQueuedCallable) {
            $cache = $job->uniqueVia();
            $data['unique'] = [
                'id' => $job->uniqueId(),
                'for' => $job->uniqueFor(),
                'store' => $cache instanceof CacheRepository ? $cache->getName() : null,
            ];
        }

        return $data;
    }

    protected static function restoreChainedJob(mixed $raw): CallQueuedCallable
    {
        $data = \is_string($raw) ? \json_decode($raw, true, flags: \JSON_THROW_ON_ERROR) : $raw;

        if (!\is_array($data)) {
            throw new \RuntimeException(
                'Unable to execute chained job. Expected a decoded Storable Array Callable, but received ' .
                    'an invalid data type. Ensure you are not chaining legacy objects or closures.'
            );
        }

        if (!isset($data['storableCallable'])) {
            return CallQueuedCallable::create($data);
        }

        $class = \is_string($data['class'] ?? null) && \is_a($data['class'], CallQueuedCallable::class, true)
            ? $data['class']
            : CallQueuedCallable::class;
        $job = $class::create($data['storableCallable']);

        if (\is_array($data['unique'] ?? null) && \method_exists($job, 'setUniqueId')) {
            $job->setUniqueId(isset($data['unique']['id']) ? (string)$data['unique']['id'] : null)
                ->setUniqueFor(isset($data['unique']['for']) ? (int)$data['unique']['for'] : null)
                ->setUniqueCacheStore(isset($data['unique']['store']) ? (string)$data['unique']['store'] : null);
        }

        $public = (static fn(object $job): array => \get_object_vars($job))->bindTo(null, null)($job);

        foreach (\array_diff_key($data, \array_flip(['storableCallable', 'class', 'unique'])) as $key => $value) {
            if (!\array_key_exists($key, $public)) {
                continue;
            }

            $job->{$key} = match (true) {
                'delay' === $key && \is_string($value) && \str_starts_with($value, 'datetime:') =>
                    Carbon::parse(\substr($value, 9)),
                'delay' === $key && \is_string($value) && \str_starts_with($value, 'dateinterval:') =>
                    new \DateInterval(\substr($value, 13)),
                default => $value,
            };
        }

        return $job;
    }

    /**
     * Dispatch the next job on the chain.
     *
     * @return void
     */
    public function dispatchNextJobInChain()
    {
        if ([] !== $this->chained) {
            $nextItem = self::restoreChainedJob(\array_shift($this->chained));

            \dispatch(\tap($nextItem, function ($next) {
                $next->chained = $this->chained;

                $next->onConnection($next->connection ?: $this->chainConnection);
                $next->onQueue($next->queue ?: $this->chainQueue);

                $next->chainConnection = $this->chainConnection;
                $next->chainQueue = $this->chainQueue;
                $next->chainCatchCallbacks = $this->chainCatchCallbacks;
            }));
        }
    }

    /**
     * Invoke all the chain's failed job callbacks.
     *
     * @param \Throwable $e
     * @return void
     */
    public function invokeChainCatchCallbacks($e)
    {
        collect($this->chainCatchCallbacks)->each(function ($callback) use ($e) {
            $callback($e);
        });
    }
}
