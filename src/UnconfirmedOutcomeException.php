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
 * The call was answered, but the body code (e.g. "201"/PENDING_BILLING) means the request was only accepted,
 * not confirmed: the outcome is still pending, not a success and not a definite failure. Wait for the
 * webhook or requery, and never resend it under a new reference. Mirrors nomba-node-sdk's UnconfirmedOutcomeError.
 */
class UnconfirmedOutcomeException extends \RuntimeException
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly string $nombaCode,
        public readonly mixed $data,
        public readonly ?string $idempotencyKey,
    ) {
        parent::__construct(
            "Outcome pending for $method $path (code \"$nombaCode\""
            . ($idempotencyKey !== null ? ", idempotencyKey \"$idempotencyKey\"" : '')
            . '); not a success, not a definite failure. Check its status (webhook or requery) before '
            . 'resending it under a new reference.',
        );
    }
}
