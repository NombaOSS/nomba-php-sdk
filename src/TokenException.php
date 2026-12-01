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
 * Issuing or refreshing the access token failed: no API request was sent, since there was nothing to
 * authenticate it with. Distinguishes "we never got a token" from OutcomeUnknownException's "we sent a
 * request and don't know what happened to it". Mirrors nomba-node-sdk's TokenError.
 */
class TokenException extends \RuntimeException
{
    /**
     * @param string $action "issue" or "refresh" — which auth call failed
     * @param \Throwable $previous the underlying failure, available via getPrevious()
     */
    public function __construct(string $action, \Throwable $previous)
    {
        parent::__construct("Could not $action a token; no request was sent: " . $previous->getMessage(), 0, $previous);
    }
}
