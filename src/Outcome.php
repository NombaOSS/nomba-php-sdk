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
 * Classifies a money-moving response into success/pending, mirroring nomba-node-sdk's settle(). Definite
 * failures (a body code outside the caller's okCodes) already throw NombaException in Nomba::send() before
 * this runs, so only the success/pending split remains: any code in $pendingCodes is pending, everything
 * else accepted by okCodes is success. An unrecognized code is never assumed to mean success.
 */
final class Outcome
{
    /**
     * @param string $method the request's HTTP method, carried for the exception message only
     * @param string $path the request's path, carried for the exception message only
     * @param string $code the response body's code field
     * @param mixed $data the response body's data field
     * @param list<string> $pendingCodes which values of $code mean "pending" rather than "success"
     * @param callable|null $onSuccess runs on success instead of just returning $data
     * @param callable|null $onPending runs on a pending code instead of throwing UnconfirmedOutcomeException
     * @param string|null $idempotencyKey carried into UnconfirmedOutcomeException, so a retry can reuse it
     * @return mixed $data (or $onSuccess's return value) on success; $onPending's return value on pending
     * @throws UnconfirmedOutcomeException $code is in $pendingCodes and no $onPending was given.
     */
    public static function settle(
        string $method,
        string $path,
        string $code,
        mixed $data,
        array $pendingCodes,
        ?callable $onSuccess,
        ?callable $onPending,
        ?string $idempotencyKey,
    ): mixed {
        if (!in_array($code, $pendingCodes, true)) {
            return $onSuccess ? $onSuccess($data) : $data;
        }
        return $onPending
            ? $onPending($data)
            : throw new UnconfirmedOutcomeException($method, $path, $code, $data, $idempotencyKey);
    }
}
