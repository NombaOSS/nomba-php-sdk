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
 * A money-moving call was made without an idempotency key, on an endpoint that has no other caller-supplied
 * reference field (unlike e.g. transfers, which default to merchantTxRef). The SDK refuses to generate a
 * random one here: a dropped response that gets retried with a fresh random key would create a second,
 * separate payout or collection instead of being recognized as the same one. Mirrors nomba-node-sdk's
 * IdempotencyKeyAbsentError.
 */
class IdempotencyKeyAbsentException extends \RuntimeException
{
    public function __construct(
        /** The field name that must be set in the request body. */
        public readonly string $field,
        /** The API endpoint being called. */
        public readonly string $path,
    ) {
        parent::__construct("$field is required for $path; provide a stable, caller-controlled idempotency key instead of leaving it to be generated.");
    }
}
