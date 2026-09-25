<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 Nomba. All rights reserved.
 *
 * This software is the confidential and proprietary information of Nomba.
 * You shall not disclose such Confidential Information and shall use it only
 * in accordance with the terms of the license agreement you entered into with
 * Nomba.
 * 
 * @package Nomba\SDK
 * @author Nomba <support@nomba.com>
 * @license MIT
 * @version 1.0.0
 * @link https://developer.nomba.com
 * @since 1.0.0
 * @category Nomba
 * @copyright 2026 Nomba
 */

namespace Nomba;

/** @internal */
final class Util
{
    // Path ids come from callers; reject values that would change the endpoint ("", ".", "..").
    public static function pathId(string $v): string
    {
        if ($v === '' || $v === '.' || $v === '..') {
            throw new \InvalidArgumentException("Invalid id \"$v\"");
        }
        return rawurlencode($v);
    }

    // The API returns cursor "" on the last page; the docs say to send a cursor only when given one.
    public static function pageQuery(array $params): array
    {
        $params['cursor'] = ($params['cursor'] ?? '') ?: null;
        return $params;
    }

    /** A random RFC 4122 v4 UUID. */
    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    // A header-safe idempotency key: printable ASCII, no spaces.
    public static function assertKey(string $key): void
    {
        if (!preg_match('/^[\x21-\x7e]+$/', $key)) {
            throw new \InvalidArgumentException("Invalid idempotency key \"$key\": use printable ASCII without spaces");
        }
    }

    /**
     * Yields every item across pages, following `cursor` until the API returns none.
     * Lazy: a page is fetched only when the previous one is consumed.
     *
     * @param callable(?string): array{results?: array, cursor?: string} $fetchPage
     */
    public static function paginate(callable $fetchPage): \Generator
    {
        $cursor = null;
        do {
            $page = $fetchPage($cursor);
            foreach ($page['results'] ?? [] as $item) {
                yield $item;
            }
            $cursor = $page['cursor'] ?? null;
        } while ($cursor);
    }
}
