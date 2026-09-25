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

/** Thrown for any non-2xx response, or a 2xx whose body code is not "00". */
class NombaException extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        /** Nomba's body code, e.g. "400" or "01". (getCode() is PHP's int code and stays 0.) */
        public readonly string $nombaCode,
        public readonly string $description,
    ) {
        parent::__construct("[$nombaCode] $description");
    }
}
