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

namespace Nomba\DirectDebits\V1;

use Nomba\Nomba;
use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Util;

/**
 * Recurring debit mandates: create a mandate once, then pull payments from the customer's bank account on
 * your own schedule.
 *
 * @see https://developer.nomba.com/docs/api-reference/direct-debits
 */
final class DirectDebits
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * POST /v1/direct-debits.
     * ponytail: this endpoint's response envelope is { responseCode, responseMessage, data }, unlike every
     * other endpoint's { code, description, data }; confirmed from the spec's own example, not guessed.
     *
     * frequency is typed to the spec's enum: VARIABLE, WEEKLY, EVERY_TWO_WEEKS, MONTHLY, EVERY_TWO_MONTHS ...
     * EVERY_TWELVE_MONTHS. The prose guide's table has QUARTERLY but no EVERY_TWO_WEEKS; the two disagree and
     * haven't been checked against a real call.
     *
     * @param array{customerAccountNumber: string, bankCode: string, customerName: string, customerAddress?: string, customerAccountName: string, amount: int|float, frequency: string, narration?: string, customerPhoneNumber?: string, merchantReference: string, startDate: string, endDate: string, customerEmail: string, startImmediately?: bool} $params
     *        merchantReference is a numeric string, unique per transaction, and the default idempotency key.
     * @return array{mandateId: string, merchantReference: string, phoneNumber: string, description: string}|null
     * @throws NombaException a required field is missing or invalid, or the call failed.
     * @throws OutcomeUnknownException a timeout, network error or 5xx left the mandate's creation unconfirmed; check it (webhook or getMandateStatus) before retrying with the same merchantReference.
     */
    public function createMandate(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request(
            'POST',
            '/v1/direct-debits',
            body: $params,
            idempotencyKey: $idempotencyKey ?? $params['merchantReference'] ?? null,
            codeField: 'responseCode',
            descriptionField: 'responseMessage',
        );
    }

    /**
     * GET /v1/direct-debits/status?mandateId={mandateId}
     *
     * @return array|null the mandate's current status
     * @throws NombaException $mandateId does not match a mandate, or the call failed.
     */
    public function getMandateStatus(string $mandateId): ?array
    {
        return $this->client->request('GET', '/v1/direct-debits/status', query: ['mandateId' => $mandateId]);
    }

    /**
     * POST /v1/direct-debits/debit-mandate. There is no per-transaction reference to default the idempotency
     * key to (mandateId is stable across every debit on that mandate), so pass your own if you need retries
     * deduplicated; otherwise the client generates a fresh one per call.
     *
     * @param array{mandateId: string, amount: string} $params amount is a decimal string, e.g. "110.00"
     * @return array|null the debit result
     * @throws NombaException the mandate is not active or the debit was rejected (4xx).
     * @throws OutcomeUnknownException a timeout, network error or 5xx left the debit's outcome unknown; check it (webhook or getMandateStatus) before retrying with the same idempotencyKey.
     */
    public function debitMandate(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/direct-debits/debit-mandate', body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * GET /v1/direct-debits/mandates. The spec types items as a single object; the guide's example shows an
     * array (typed here as the guide shows). Dates may come back as [year, month, day, hour, minute] arrays.
     *
     * @param array{page: int, pageSize: int, from?: string, to?: string, status?: string} $params
     * @return array|null one page of mandates matching $params
     * @throws NombaException the call failed.
     */
    public function listMandates(array $params): ?array
    {
        return $this->client->request('GET', '/v1/direct-debits/mandates', query: $params);
    }

    /**
     * PUT /v1/direct-debits/update-status. mandateId is not a safe default idempotency key (same reasoning
     * as debitMandate); pass your own if you need a retry deduplicated.
     *
     * @param array{mandateId: string, status: 'SUSPEND'|'ACTIVE'|'DELETE'} $params
     * @return array|null the mandate's updated status
     * @throws NombaException $params['mandateId'] does not match a mandate, or the call failed.
     */
    public function updateMandateStatus(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('PUT', '/v1/direct-debits/update-status', body: $params, idempotencyKey: $idempotencyKey);
    }
}
