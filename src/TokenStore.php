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

/**
 * Where the SDK keeps the current token. Processes that share a store should also share a TokenLock.
 *
 * Contract: get, set and clear must be atomic and durable. Store errors never fail a request: the SDK
 * retries set twice, then keeps the token in process memory and reports the error through onStoreError.
 *
 * A token is array{businessId: string, access_token: string, refresh_token: string, expiresAt: string},
 * expiresAt being ISO 8601 UTC. It is plain data, so json_encode it for storage.
 *
 * @phpstan-type TokenData array{businessId: string, access_token: string, refresh_token: string, expiresAt: string}
 */
interface TokenStore
{
    /** @return TokenData|null */
    public function get(): ?array;

    /** @param TokenData $token */
    public function set(array $token): void;

    public function clear(): void;
}
