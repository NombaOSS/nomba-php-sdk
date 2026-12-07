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

namespace Nomba\Bills\V2;

use Nomba\Nomba;
use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\UnconfirmedOutcomeException;
use Nomba\Util;

/**
 * Electricity bill payments (v2 has purchase endpoints only; lookups are in Nomba\Bills\V1\BillElectricity).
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
     * @param array{disco: string, merchantTxRef?: string, payerName: string, amount: int|float, customerId: string, meterType: string} $params
     * @param array{idempotencyKey?: string, onSuccess?: callable, onPending?: callable} $options
     *        onPending runs instead of throwing UnconfirmedOutcomeException when code "201" (processing) comes back.
     * @return mixed the payment result, or whatever $options['onSuccess']/['onPending'] returns
     * @throws NombaException the payment was rejected (4xx), e.g. an invalid meter number or insufficient funds.
     * @throws OutcomeUnknownException a timeout, network error or 5xx left the payment's outcome unknown; check it (webhook or requery) before retrying with the same merchantTxRef.
     * @throws UnconfirmedOutcomeException the payment is pending (code "201") and no onPending handler was given.
     */
    public function payElectricity(array $params, array $options = []): mixed
    {
        return $this->pay('/v2/bill/electricity', $params, $options);
    }

    /**
     * POST /v2/bill/electricity/{subAccountId}. Pays from a sub account.
     *
     * @throws NombaException $subAccountId is not one of your sub accounts, or the payment was rejected (4xx).
     * @throws OutcomeUnknownException a timeout, network error or 5xx left the payment's outcome unknown.
     * @throws UnconfirmedOutcomeException the payment is pending and no onPending handler was given.
     */
    public function payElectricityFromSubAccount(string $subAccountId, array $params, array $options = []): mixed
    {
        return $this->pay('/v2/bill/electricity/' . Util::pathId($subAccountId), $params, $options);
    }

    // merchantTxRef is the default idempotency key, as for every bill payment; generated if the
    // caller didn't supply one, so a retry after an unknown outcome still has a reference to reuse.
    private function pay(string $path, array $params, array $options): mixed
    {
        $params = Util::withDefaultRef($params, 'merchantTxRef');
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
