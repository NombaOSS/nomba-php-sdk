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

namespace Nomba\Checkout\V1;

use Nomba\Nomba;
use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Util;

/**
 * Online checkout. Order currency: NGN, CDF, USD (the guide also lists EUR and GBP, activated on request).
 *
 * @see https://developer.nomba.com/docs/api-reference/checkout
 */
final class Checkout
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * POST /v1/checkout/order. Send the customer to checkoutLink to pay. The returned orderReference is the
     * Nomba-generated order id, not yours; use it as id with idType "ORDER_ID".
     * Verified against a real sandbox call to use /v1/checkout/order, not /sandbox/checkout/order as the
     * sandbox-testing guide claims (that path 404s); sandbox and production share this path.
     *
     * @param array{order: array{orderReference?: string, customerId?: string, callbackUrl: string, customerEmail: string, amount: int|float, currency: string, accountId?: string, allowedPaymentMethods?: list<string>, splitRequest?: array, orderMetaData?: array<string, string>}, tokenizeCard?: bool} $params
     * @return array|null the created order, including checkoutLink and orderReference
     * @throws NombaException a required field is missing or invalid, or the call failed.
     * @throws OutcomeUnknownException a timeout, network error or 5xx left the order's creation unconfirmed; check it (webhook or fetchTransaction) before retrying with the same orderReference.
     */
    public function createOrder(array $params, ?string $idempotencyKey = null): ?array
    {
        // Your own orderReference is the natural idempotency key for an order; failing both, the client generates a UUID.
        return $this->client->request('POST', '/v1/checkout/order', body: $params, idempotencyKey: $idempotencyKey ?? $params['order']['orderReference'] ?? null);
    }

    /**
     * GET /v1/checkout/transaction. Verified in sandbox; see the note on createOrder.
     *
     * @param array{idType?: 'ORDER_ID'|'ORDER_REFERENCE', id?: string} $params
     * @return array|null the matching transaction
     * @throws NombaException $params does not match a transaction, or the call failed.
     */
    public function fetchTransaction(array $params = []): ?array
    {
        return $this->client->request('GET', '/v1/checkout/transaction', query: $params);
    }

    /**
     * POST /v1/checkout/order/cancel. Only for orders not yet paid; use refund after payment.
     *
     * @throws NombaException the order is already paid or does not exist, or the call failed.
     */
    public function cancelOrder(string $orderReference, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/checkout/order/cancel', body: ['orderReference' => $orderReference], idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/checkout/refund. Verified in sandbox; see the note on createOrder.
     *
     * @param array{transactionId: string, amount?: int|float, accountNumber?: string, bankCode?: string} $params
     *        amount for a partial refund; accountNumber and bankCode to refund by bank transfer.
     * @return array|null the refund result
     * @throws NombaException the transaction is not refundable, or the call failed.
     * @throws OutcomeUnknownException a timeout, network error or 5xx left the refund's outcome unknown; check it before retrying with the same idempotencyKey.
     */
    public function refund(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/checkout/refund', body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/checkout/tokenized-card-payment. Check status on the result: it says whether the charge went through.
     *
     * @param array{tokenKey: string, order?: array} $params
     * @return array|null the charge result
     * @throws NombaException tokenKey does not match a saved card, or the call failed.
     * @throws OutcomeUnknownException a timeout, network error or 5xx left the charge's outcome unknown.
     */
    public function chargeTokenizedCard(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/checkout/tokenized-card-payment', body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * GET /v1/checkout/tokenized-card-data. nextPage is "0" when there are no more pages.
     *
     * @param array{customerEmail?: string, startDate?: string, endDate?: string, page?: int} $params
     * @return array{tokenizedCardDataList: array, nextPage: string}|null
     * @throws NombaException the call failed.
     */
    public function listTokenizedCards(array $params = []): ?array
    {
        return $this->client->request('GET', '/v1/checkout/tokenized-card-data', query: $params);
    }

    /**
     * Every tokenized card matching the filters, across all pages. Starts at $params['page'] if given.
     *
     * @return \Generator<array> yields each page's cards lazily, fetching the next page only once consumed
     * @throws NombaException a page's fetch failed.
     */
    public function iterateTokenizedCards(array $params = []): \Generator
    {
        return Util::paginate(function (?string $cursor) use ($params) {
            $r = $this->listTokenizedCards($cursor ? array_merge($params, ['page' => (int) $cursor]) : $params);
            // nextPage is "0" when there are no more pages.
            $next = ($r['nextPage'] ?? '') !== '0' ? (string) ($r['nextPage'] ?? '') : '';
            return ['results' => $r['tokenizedCardDataList'] ?? [], 'cursor' => $next];
        });
    }

    /**
     * POST /v1/checkout/tokenized-card-data
     *
     * @param array{tokenKey: string, currentEmailAddress: string, newEmailAddress: string} $params
     * @throws NombaException tokenKey does not match a saved card, or the call failed.
     */
    public function updateTokenizedCard(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/checkout/tokenized-card-data', body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * DELETE /v1/checkout/tokenized-card-data
     *
     * @throws NombaException $tokenKey does not match a saved card, or the call failed.
     */
    public function deleteTokenizedCard(string $tokenKey, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('DELETE', '/v1/checkout/tokenized-card-data', body: ['tokenKey' => $tokenKey], idempotencyKey: $idempotencyKey);
    }
}
