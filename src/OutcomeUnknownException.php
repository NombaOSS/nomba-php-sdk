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
 * A mutating request failed in a way that does not say whether it was processed (timeout, network error,
 * 5xx, or a 409). The SDK makes one attempt at a mutating call: a sandbox check (2026-09-22) found Nomba's
 * X-Idempotent-key does not dedupe retried transfers or checkout orders. It may already have gone through.
 * Check its status (webhook or requery) before retrying it yourself, with the same idempotencyKey.
 */
class OutcomeUnknownException extends \RuntimeException
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly string $idempotencyKey,
        public readonly int $attempts,
        \Throwable $previous,
    ) {
        parent::__construct(
            "Outcome unknown for $method $path (idempotencyKey \"$idempotencyKey\"); it may have been processed. "
            . 'X-Idempotent-key is not verified to dedupe retries, so check its status (webhook or requery) '
            . 'before retrying it yourself. Do not send it as a new request.',
            0,
            $previous,
        );
    }
}
