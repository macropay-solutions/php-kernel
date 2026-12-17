<?php

namespace MacropaySolutions\Kernel\Broadcasting;

use MacropaySolutions\Kernel\Cache\Repository as CacheRepository;
use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Contracts\Cache\Repository;
use MacropaySolutions\Kernel\Contracts\Queue\ShouldBeUnique;
use MacropaySolutions\Kernel\Queue\CallQueuedCallable;
use MacropaySolutions\Kernel\Queue\UniqueCallQueuedCallable;

class UniqueBroadcastEvent extends BroadcastEvent implements ShouldBeUnique
{
    /**
     * The unique lock identifier.
     *
     * @var mixed
     */
    public $uniqueId;

    /**
     * The number of seconds the unique lock should be maintained.
     *
     * @var int
     */
    public $uniqueFor;

    /**
     * Create a new event instance.
     *
     * @param mixed $event
     * @return void
     */
    public function __construct($event)
    {
        $this->uniqueId = get_class($event);

        if (method_exists($event, 'uniqueId')) {
            $this->uniqueId .= $event->uniqueId();
        } elseif (property_exists($event, 'uniqueId')) {
            $this->uniqueId .= $event->uniqueId;
        }

        if (method_exists($event, 'uniqueFor')) {
            $this->uniqueFor = $event->uniqueFor();
        } elseif (property_exists($event, 'uniqueFor')) {
            $this->uniqueFor = $event->uniqueFor;
        }

        parent::__construct($event);
    }

    /**
     * Resolve the cache implementation that should manage the event's uniqueness.
     *
     * @return \MacropaySolutions\Kernel\Contracts\Cache\Repository
     */
    public function uniqueVia()
    {
        return method_exists($this->event, 'uniqueVia')
            ? $this->event->uniqueVia()
            : Container::getInstance()->make(Repository::class);
    }

    public function toStorableCallable(): CallQueuedCallable
    {
        $callable = parent::toStorableCallable();
        $unique = UniqueCallQueuedCallable::create($callable->storableCallable);

        foreach (\get_object_vars($callable) as $key => $value) {
            $unique->{$key} = $value;
        }

        $cache = \method_exists($this->event, 'uniqueVia') ? $this->event->uniqueVia() : null;

        return $unique->setUniqueId((string)$this->uniqueId)
            ->setUniqueFor(null === $this->uniqueFor ? null : (int)$this->uniqueFor)
            ->setUniqueCacheStore($cache instanceof CacheRepository ? $cache->getName() : null);
    }
}
