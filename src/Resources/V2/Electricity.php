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

namespace Nomba\Resources\V2;

use Nomba\Nomba;
use Nomba\Util;

/**
 * Electricity bill payments (v2 has purchase endpoints only; lookups are in Nomba\Resources\V1\BillElectricity).
 * A call that throws a NombaException with a 4xx status was rejected and did nothing. Any other failure (5xx,
 * network error, timeout) leaves the outcome unknown: keep the same merchantTxRef, wait for the webhook or
 * requery, and never send the payment again under a new reference.
 *
 * The v2 reference documents code "200" (done) or "201" (still processing), and data.status SUCCESS or
 * PENDING_BILLING; the guides show "00" for success too, so both are accepted. Code "201" settles as pending.
 *
 * @see https://developer.nomba.com/docs/api-reference/bills
 */
final class Electricity
{
    private const OK_CODES = ['00', '200', '201'];
    private const PENDING_CODES = ['201'];

    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * POST /v2/bill/electricity, from the parent account. Prepaid meters get the token in meta.phcnToken.
     *
     * @param array{disco: string, merchantTxRef: string, payerName: string, amount: int|float, customerId: string, meterType: string} $params
     * @param array{idempotencyKey?: string, onSuccess?: callable, onPending?: callable} $options
     *        onPending runs instead of throwing UnconfirmedOutcomeException when code "201" (processing) comes back.
     */
    public function payElectricity(array $params, array $options = []): mixed
    {
        return $this->pay('/v2/bill/electricity', $params, $options);
    }

    /** POST /v2/bill/electricity/{subAccountId}. Pays from a sub account. */
    public function payElectricityFromSubAccount(string $subAccountId, array $params, array $options = []): mixed
    {
        return $this->pay('/v2/bill/electricity/' . Util::pathId($subAccountId), $params, $options);
    }

    // merchantTxRef is the default idempotency key, as for every bill payment.
    private function pay(string $path, array $params, array $options): mixed
    {
        return $this->client->request(
            'POST',
            $path,
            body: $params,
            okCodes: self::OK_CODES,
            idempotencyKey: $options['idempotencyKey'] ?? $params['merchantTxRef'] ?? null,
            pendingCodes: self::PENDING_CODES,
            onSuccess: $options['onSuccess'] ?? null,
            onPending: $options['onPending'] ?? null,
        );
    }
}
