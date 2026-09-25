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
