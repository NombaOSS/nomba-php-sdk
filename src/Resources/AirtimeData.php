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
 * Airtime and data top-ups, from the parent account. Networks: GLO, MTN, 9MOBILE, AIRTEL (lowercase accepted).
 *
 * @see https://developer.nomba.com/docs/products/airtime-and-data
 */
final class AirtimeData
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * GET /v1/bill/data-plan/{telco}
     *
     * @return list<array{amount: int|float, plan: string, productId: string}> pass productId to buyData
     */
    public function dataPlans(string $telco): ?array
    {
        return $this->client->request('GET', '/v1/bill/data-plan/' . Util::pathId($telco));
    }

    /**
     * POST /v1/bill/topup. The guide's example answers code "202" ("Processing...") for a purchase that is
     * still in flight: treated as pending, not a success, per Outcome::settle.
     *
     * @param array{amount: int|float, phoneNumber: string, network: string, merchantTxRef: string, senderName?: string} $params
     *        phoneNumber is 11 to 13 characters; merchantTxRef is unique per purchase and the default idempotency key.
     * @param array{idempotencyKey?: string, onSuccess?: callable, onPending?: callable} $options
     *        onPending runs instead of throwing UnconfirmedOutcomeException when code "202" (processing) comes back.
     */
    public function buyAirtime(array $params, array $options = []): mixed
    {
        return $this->client->request(
            'POST',
            '/v1/bill/topup',
            body: $params,
            okCodes: ['00', '202'],
            idempotencyKey: $options['idempotencyKey'] ?? $params['merchantTxRef'] ?? null,
            pendingCodes: ['202'],
            onSuccess: $options['onSuccess'] ?? null,
            onPending: $options['onPending'] ?? null,
        );
    }

    /**
     * POST /v1/bill/data. Buying by amount is deprecated and not supported here.
     *
     * @param array{productId: string, phoneNumber: string, network: string, merchantTxRef: string, senderName?: string} $params
     */
    public function buyData(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/bill/data', body: $params, idempotencyKey: $idempotencyKey ?? $params['merchantTxRef'] ?? null);
    }
}
