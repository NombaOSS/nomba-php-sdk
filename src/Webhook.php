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
 * Verifies that an incoming webhook request really came from Nomba, before you act on it.
 *
 * @see https://developer.nomba.com/docs/api-basics/webhook
 */
final class Webhook
{
    /**
     * True when $signature (the nomba-signature header) matches the event, signed with your dashboard's
     * webhook signature key and the nomba-timestamp header.
     * A missing or malformed signature or body returns false rather than throwing.
     * The docs compare signatures case-insensitively, so this does too.
     *
     * @param string|array $body the raw request body (a JSON string) or the already-decoded event
     * @param string|null $signature the `nomba-signature` request header
     * @param string $timestamp the `nomba-timestamp` request header
     * @param string $secret your dashboard's webhook signature key
     * @return bool true if the request is authentic, false otherwise (never throws)
     */
    public static function verify(string|array $body, ?string $signature, string $timestamp, string $secret): bool
    {
        if ($signature === null) {
            return false;
        }
        $event = is_string($body) ? json_decode($body, true) : $body;
        if (!is_array($event)) {
            return false;
        }
        $expected = strtolower(self::signature($event, $secret, $timestamp));
        return hash_equals($expected, strtolower($signature));
    }

    /**
     * The base64 HMAC-SHA256 of the signing string the docs define:
     * event_type:requestId:userId:walletId:transactionId:type:time:responseCode:timestamp,
     * with a missing field (or a responseCode of "null") as "".
     */
    private static function signature(array $event, string $secret, string $timestamp): string
    {
        $merchant = $event['data']['merchant'] ?? [];
        $tx = $event['data']['transaction'] ?? [];
        $responseCode = ($tx['responseCode'] ?? null) === 'null' ? '' : ($tx['responseCode'] ?? '');
        $fields = [
            $event['event_type'] ?? '',
            $event['requestId'] ?? '',
            $merchant['userId'] ?? '',
            $merchant['walletId'] ?? '',
            $tx['transactionId'] ?? '',
            $tx['type'] ?? '',
            $tx['time'] ?? '',
            $responseCode,
            $timestamp,
        ];
        $signed = implode(':', array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $fields));
        return base64_encode(hash_hmac('sha256', $signed, $secret, true));
    }
}
