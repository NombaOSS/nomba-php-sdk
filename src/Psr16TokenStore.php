<?php

declare(strict_types=1);

namespace Nomba;

use Psr\SimpleCache\CacheInterface;

/**
 * Keeps the token in any PSR-16 cache (Redis, Memcached, Laravel's Cache::store(), ...), shared across servers.
 * Pair it with a TokenLock over the same infrastructure, e.g. SymfonyTokenLock. Needs psr/simple-cache.
 */
final class Psr16TokenStore implements TokenStore
{
    /** @param string $key use one key per Nomba client when several share a cache */
    public function __construct(private readonly CacheInterface $cache, private readonly string $key = 'nomba.token')
    {
    }

    public function get(): ?array
    {
        $token = $this->cache->get($this->key);
        return is_array($token) ? $token : null;
    }

    public function set(array $token): void
    {
        if (!$this->cache->set($this->key, $token)) {
            throw new \RuntimeException("The cache did not store \"$this->key\"");
        }
    }

    public function clear(): void
    {
        $this->cache->delete($this->key);
    }
}
