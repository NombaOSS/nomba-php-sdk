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

/** @internal Shared helpers used by the resource classes; not part of the public API. */
final class Util
{
    /**
     * URL-encodes a path segment supplied by the caller (e.g. a sub-account or terminal id), and rejects
     * values that would otherwise change which endpoint gets called.
     *
     * @throws \InvalidArgumentException $v is "", ".", or ".." — each would alter the request path.
     */
    public static function pathId(string $v): string
    {
        if ($v === '' || $v === '.' || $v === '..') {
            throw new \InvalidArgumentException("Invalid id \"$v\"");
        }
        return rawurlencode($v);
    }

    /**
     * Normalizes a page-params array before sending it as a query string: the API returns cursor "" on the
     * last page, and the docs say to send a cursor only when one was given.
     *
     * @param array{limit?: int, cursor?: string} $params
     * @return array{limit?: int, cursor?: string|null}
     */
    public static function pageQuery(array $params): array
    {
        $params['cursor'] = ($params['cursor'] ?? '') ?: null;
        return $params;
    }

    /**
     * Resolves a required idempotency key for an endpoint with no other caller-supplied reference field to
     * fall back on (e.g. GlobalPayout, GlobalCollections). Unlike a plain `?:` chain, a key of "0" is not
     * treated as absent.
     *
     * @param string|null ...$candidates checked in order; the first non-null, non-empty string wins
     * @throws IdempotencyKeyAbsentException every candidate is null or ""
     */
    public static function requireKey(string $path, ?string ...$candidates): string
    {
        foreach ($candidates as $key) {
            if ($key !== null && $key !== '') {
                return $key;
            }
        }
        throw new IdempotencyKeyAbsentException('idempotencyKey', $path);
    }

    /**
     * Validates data read back from a token store (a file or cache entry, so not to be trusted blindly) as a
     * well-formed token, rather than letting a corrupted or stale entry crash later on a missing key.
     *
     * @return array{businessId: string, access_token: string, refresh_token: string, expiresAt: string}|null
     */
    public static function asTokenData(mixed $v): ?array
    {
        if (
            !is_array($v)
            || !isset($v['businessId'], $v['access_token'], $v['refresh_token'], $v['expiresAt'])
            || !is_string($v['businessId'])
            || !is_string($v['access_token'])
            || !is_string($v['refresh_token'])
            || !is_string($v['expiresAt'])
        ) {
            return null;
        }
        return [
            'businessId' => $v['businessId'],
            'access_token' => $v['access_token'],
            'refresh_token' => $v['refresh_token'],
            'expiresAt' => $v['expiresAt'],
        ];
    }

    /**
     * Fills $field with a generated UUID when the caller left it unset or empty, so a mutating call always
     * has its own reference to dedupe retries by, even if the caller didn't supply one.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function withDefaultRef(array $params, string $field): array
    {
        if (($params[$field] ?? '') === '') {
            $params[$field] = self::uuid();
        }
        return $params;
    }

    /** @return string a random RFC 4122 v4 UUID, used as a default idempotency key. */
    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /**
     * Guards the X-Idempotent-key header value before it is sent.
     *
     * @throws \InvalidArgumentException $key contains anything other than printable ASCII, or a space.
     */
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
     * @param callable(?string): (array{results?: array, cursor?: string}|null) $fetchPage fetches one page, given the previous page's cursor (null for the first page)
     * @return \Generator<mixed> yields each page's items in order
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
