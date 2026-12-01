<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 Nomba
 *
 * This source file is subject to the MIT license that is bundled with this
 * source code in the LICENSE file.
 *
 * @package Nomba\SDK
 * @author Nomba <support@nomba.com>
 * @license MIT
 * @version 1.0.0 x-release-please-version
 * @link https://developer.nomba.com
 * @since 1.0.0
 * @category Nomba
 * @copyright 2026 Nomba
 */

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
