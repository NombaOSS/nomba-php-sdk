<?php

declare(strict_types=1);

namespace Nomba;

/**
 * Where the SDK keeps the current token. Processes that share a store should also share a TokenLock.
 *
 * Contract: get, set and clear must be atomic and durable. Store errors never fail a request: the SDK
 * retries set twice, then keeps the token in process memory and reports the error through onStoreError.
 *
 * A token is array{businessId: string, access_token: string, refresh_token: string, expiresAt: string},
 * expiresAt being ISO 8601 UTC. It is plain data, so json_encode it for storage.
 */
interface TokenStore
{
    public function get(): ?array;

    public function set(array $token): void;

    public function clear(): void;
}
