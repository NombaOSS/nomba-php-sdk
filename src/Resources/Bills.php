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

namespace Nomba\Resources;

use Nomba\Nomba;
use Nomba\Util;

/**
 * Bill payments, from the parent account. The spec lists no required request fields; the guides mark all of
 * them required, so the shapes follow the guides.
 *
 * @see https://developer.nomba.com/docs/products/bills
 */
final class Bills
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * GET /v1/bill/electricity/discos. The spec types the data as one object; the guide shows a list.
     *
     * @return list<array{id: string, name: string}> pass id as disco
     */
    public function electricityProviders(): ?array
    {
        return $this->client->request('GET', '/v1/bill/electricity/discos');
    }

    /** GET /v1/bill/betting/providers. Pass id as providerId / bettingProvider. */
    public function bettingProviders(): ?array
    {
        return $this->client->request('GET', '/v1/bill/betting/providers');
    }

    /**
     * GET /v1/bill/cableTvProduct. Documented in the guide only. The guide lists dstv, gotv, startimes and ShowMax.
     *
     * @return list<array{subScriptionType: string, amount: int|float}>
     */
    public function cableTvPlans(string $cableTvType): ?array
    {
        return $this->client->request('GET', '/v1/bill/cableTvProduct', query: ['cableTvType' => $cableTvType]);
    }

    /**
     * GET /v1/bill/electricity/lookup. Returns the customer's name.
     *
     * @param array{disco: string, customerId: string} $params
     */
    public function lookupElectricity(array $params): ?string
    {
        return $this->client->request('GET', '/v1/bill/electricity/lookup', query: $params);
    }

    /**
     * GET /v1/bill/cabletv/lookup. Returns the customer's name.
     *
     * @param array{cableTvType: string, customerId: string} $params
     */
    public function lookupCableTv(array $params): ?string
    {
        return $this->client->request('GET', '/v1/bill/cabletv/lookup', query: $params);
    }

    /**
     * GET /v1/bill/betting/lookup. Returns the customer's name.
     *
     * @param array{providerId: string, customerId: string} $params
     */
    public function lookupBetting(array $params): ?string
    {
        return $this->client->request('GET', '/v1/bill/betting/lookup', query: $params);
    }

    /**
     * POST /v1/bill/electricity. The result's meta adds phcnVendToken, phcnVendUnits, meterName, meterType and phcnCustomerAddress.
     *
     * @param array{disco: string, merchantTxRef: string, payerName: string, amount: int|float, customerId: string, meterType: string} $params
     */
    public function payElectricity(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->pay('/v1/bill/electricity', $params, $idempotencyKey);
    }

    /**
     * POST /v1/bill/cabletv
     *
     * @param array{cableTvType: string, merchantTxRef: string, payerName: string, amount: int|float, customerId: string} $params
     */
    public function subscribeCableTv(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->pay('/v1/bill/cabletv', $params, $idempotencyKey);
    }

    /**
     * POST /v1/bill/betting
     *
     * @param array{bettingProvider: string, merchantTxRef: string, phoneNumber: string, payerName: string, amount: int|float, customerId: string} $params
     */
    public function payBetting(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->pay('/v1/bill/betting', $params, $idempotencyKey);
    }

    // The docs call merchantTxRef an idempotency key, so it is the default X-Idempotent-key, as for transfers.
    private function pay(string $path, array $params, ?string $idempotencyKey): ?array
    {
        return $this->client->request('POST', $path, body: $params, idempotencyKey: $idempotencyKey ?? $params['merchantTxRef'] ?? null);
    }
}
