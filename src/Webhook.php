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

/** @see https://developer.nomba.com/docs/api-basics/webhook */
final class Webhook
{
    /**
     * True when $signature (the nomba-signature header) matches the event, signed with your dashboard's
     * webhook signature key and the nomba-timestamp header. $body is the raw request body or the decoded event.
     * A missing or malformed signature or body returns false rather than throwing.
     * The docs compare signatures case-insensitively, so this does too.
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
