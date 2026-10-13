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

namespace Nomba\GlobalCollections\V1;

use Nomba\IdempotencyKeyAbsentException;
use Nomba\Nomba;
use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Util;

/**
 * Mobile money collections (DRC).
 *
 * @see https://developer.nomba.com/docs/products/global-collections/introduction
 */
final class GlobalCollections
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * GET /v1/global-collection/drc/inflow/providers
     *
     * @return list<array{code: string, displayName: string}>|null pass code as topupVendor
     * @throws NombaException the call failed.
     */
    public function inflowProviders(): ?array
    {
        return $this->client->request('GET', '/v1/global-collection/drc/inflow/providers');
    }

    /**
     * POST /v1/global-collection/inflow/initiate. Prompts the customer to approve the charge on their phone.
     * The idempotencyKey is sent in the body, where the API dedupes on it; you must supply it yourself — the
     * SDK never generates one, to avoid a retried call double-collecting under a fresh random key. After an
     * OutcomeUnknownException, retry with the exception's idempotencyKey. After a definite rejection, use a
     * new key.
     *
     * @param array{phoneNumber: string, callbackUrl: string, amount: int|float, currency: string, topupVendor: string, idempotencyKey?: string} $params
     *        Must include idempotencyKey (or pass it as $idempotencyKey).
     * @return array{transactionReference: string, status: string, message?: string, idempotencyKey?: string}|null
     * @throws IdempotencyKeyAbsentException idempotencyKey is missing or empty.
     * @throws NombaException the request was rejected (4xx), e.g. an invalid phone number or topupVendor.
     * @throws OutcomeUnknownException a timeout, network error or 5xx left the request's outcome unknown; retry with the exception's idempotencyKey once confirmed via getTransaction.
     */
    public function initiateInflow(array $params, ?string $idempotencyKey = null): ?array
    {
        $key = Util::requireKey('/v1/global-collection/inflow/initiate', $params['idempotencyKey'] ?? null, $idempotencyKey);
        return $this->client->request('POST', '/v1/global-collection/inflow/initiate', body: array_merge($params, ['idempotencyKey' => $key]), idempotencyKey: $key);
    }

    /**
     * GET /v1/global-collection/transactions/{transactionId}, with the transactionReference from initiateInflow.
     * Status PENDING_APPROVAL: no outcome within the polling window; it can still settle later.
     *
     * @return array|null the matching transaction
     * @throws NombaException $transactionId does not match a transaction, or the call failed.
     */
    public function getTransaction(string $transactionId): ?array
    {
        return $this->client->request('GET', '/v1/global-collection/transactions/' . Util::pathId($transactionId));
    }
}
