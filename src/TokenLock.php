<?php

declare(strict_types=1);

namespace Nomba;

/**
 * A cross-process lock around token issue, refresh and revoke, so only one process authenticates at a time
 * (Nomba allows one session per client). It must expire if its holder dies, so a crash cannot block others.
 */
interface TokenLock
{
    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function synchronized(callable $fn): mixed;
}
