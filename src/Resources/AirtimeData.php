<?php

declare(strict_types=1);

namespace Nomba\Resources;

use Nomba\Nomba;
use Nomba\Util;

/**
 * Airtime and data top-ups, from the parent account. Networks: GLO, MTN, 9MOBILE, AIRTEL (lowercase accepted).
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
     * still in flight, so that is not treated as an error.
     *
     * @param array{amount: int|float, phoneNumber: string, network: string, merchantTxRef: string, senderName?: string} $params
     *        phoneNumber is 11 to 13 characters; merchantTxRef is unique per purchase and the default idempotency key.
     */
    public function buyAirtime(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/bill/topup', body: $params, okCodes: ['00', '202'], idempotencyKey: $idempotencyKey ?? $params['merchantTxRef'] ?? null);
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
