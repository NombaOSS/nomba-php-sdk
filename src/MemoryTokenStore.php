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

/** One token, this process only. Suits long-running workers; under PHP-FPM every request would re-issue. */
final class MemoryTokenStore implements TokenStore
{
    /** @var array{businessId: string, access_token: string, refresh_token: string, expiresAt: string}|null */
    private ?array $token = null;

    public function get(): ?array
    {
        return $this->token;
    }

    public function set(array $token): void
    {
        $this->token = $token;
    }

    public function clear(): void
    {
        $this->token = null;
    }
}
