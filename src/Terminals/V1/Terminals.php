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

namespace Nomba\Terminals\V1;

use Nomba\Nomba;
use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Util;

/**
 * Physical POS terminal assignment and payment prompts.
 *
 * @see https://developer.nomba.com/docs/api-reference/terminals
 */
final class Terminals
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * POST /v1/terminals/assign. Assigns a terminal to the parent account.
     *
     * @param array{serialNumber: string, terminalLabel?: string} $params
     * @throws NombaException $params['serialNumber'] is invalid or already assigned, or the call failed.
     */
    public function assignToParent(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/terminals/assign', body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/terminals/assign/{subAccountId}
     *
     * @throws NombaException $subAccountId is not one of your sub accounts, the terminal is invalid or already assigned, or the call failed.
     */
    public function assignToSubAccount(string $subAccountId, array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/terminals/assign/' . Util::pathId($subAccountId), body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/terminals/unassign
     *
     * @throws NombaException $params['serialNumber'] is not assigned to the parent account, or the call failed.
     */
    public function unassignFromParent(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/terminals/unassign', body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/terminals/unassign/{subAccountId}
     *
     * @throws NombaException $subAccountId is not one of your sub accounts, the terminal is not assigned to it, or the call failed.
     */
    public function unassignFromSubAccount(string $subAccountId, array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/terminals/unassign/' . Util::pathId($subAccountId), body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/terminals/payment-request/{terminalId}. Triggers a payment prompt on the physical terminal.
     * ponytail: the spec lists no accountId header for this endpoint, unlike every other one; sent anyway
     * since every sibling endpoint requires it and an unused header is harmless. Drop it if a real call 4xxs.
     * Defaults the idempotency key to merchantTxRef, same as transfers, so a retry after a timeout doesn't
     * re-prompt the terminal.
     *
     * @param array{merchantTxRef?: string, amount: int, currency: 'NGN'|'USD'|'CDF'} $params amount in the smallest unit (e.g. kobo)
     * @return array{paymentId: string, status: 'pending'|'completed'|'failed', amount: int|float, currency: string, createdAt: string}|null
     * @throws NombaException $terminalId does not match a terminal, or the call failed.
     * @throws OutcomeUnknownException a timeout, network error or 5xx left the prompt's outcome unknown; check it before retrying with the same merchantTxRef, to avoid re-prompting the terminal.
     */
    public function pushPaymentRequest(string $terminalId, array $params, ?string $idempotencyKey = null): ?array
    {
        $params = Util::withDefaultRef($params, 'merchantTxRef');
        return $this->client->request('POST', '/v1/terminals/payment-request/' . Util::pathId($terminalId), body: $params, idempotencyKey: $idempotencyKey ?? $params['merchantTxRef']);
    }
}
