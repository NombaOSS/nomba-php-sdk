<?php

declare(strict_types=1);

namespace Nomba;

use Symfony\Component\Lock\LockFactory;

/** A TokenLock over symfony/lock, e.g. new LockFactory(new RedisStore($redis)) for several servers. */
final class SymfonyTokenLock implements TokenLock
{
    /**
     * @param float $ttl seconds before the lock expires if its holder dies. It must outlast one auth call with
     *                   its 429 retries, so keep it well above the client's timeout.
     */
    public function __construct(
        private readonly LockFactory $factory,
        private readonly string $resource = 'nomba.token',
        private readonly float $ttl = 120.0,
    ) {
    }

    public function synchronized(callable $fn): mixed
    {
        $lock = $this->factory->createLock($this->resource, $this->ttl);
        $lock->acquire(true);
        try {
            return $fn();
        } finally {
            $lock->release();
        }
    }
}
