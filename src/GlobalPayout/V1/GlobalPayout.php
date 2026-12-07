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

namespace Nomba\GlobalPayout\V1;

use Nomba\IdempotencyKeyAbsentException;
use Nomba\Nomba;
use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Util;

/**
 * Cross-border payouts and currency exchange. Responses carry a legacy `status: false` flag even on success;
 * only `code` matters, which is what the client checks.
 *
 * Authorize calls send idempotencyKey in the body, where the API dedupes on it (same key and body replays the
 * original, with idempotentReplay). You must supply it yourself — the SDK never generates one, to avoid a
 * retried call double-paying under a fresh random key. After an OutcomeUnknownException, retry with the
 * exception's idempotencyKey; change anything about the payment and you must use a new key. At most 128
 * characters.
 *
 * @see https://developer.nomba.com/docs/products/global-payout/introduction
 */
final class GlobalPayout
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * GET /v1/global-payout/accounts. Every currency wallet with its balance. balance and availableBalance are
     * null when status is UNAVAILABLE (retry).
     *
     * @throws NombaException the call failed.
     */
    public function listAccounts(): ?array
    {
        return $this->client->request('GET', '/v1/global-payout/accounts');
    }

    /**
     * GET /v1/global-payout/accounts/{accountId}
     *
     * @throws NombaException $accountId is not one of your wallets (404), or the call failed.
     */
    public function getAccount(string $accountId): ?array
    {
        return $this->client->request('GET', '/v1/global-payout/accounts/' . Util::pathId($accountId));
    }

    /**
     * GET /v1/sandbox/global-payout/accounts. Canned test data.
     *
     * @throws NombaException the call failed.
     */
    public function listSandboxAccounts(): ?array
    {
        return $this->client->request('GET', '/v1/sandbox/global-payout/accounts');
    }

    /**
     * GET /v1/sandbox/global-payout/accounts/{accountId}. Canned test data; any id is echoed back.
     *
     * @throws NombaException the call failed.
     */
    public function getSandboxAccount(string $accountId): ?array
    {
        return $this->client->request('GET', '/v1/sandbox/global-payout/accounts/' . Util::pathId($accountId));
    }

    /**
     * GET /v1/global-payout/exchange-rates. Pass a rate's exchangeRateId as lockedExchangeRateId to use it.
     *
     * @param array{from: string, to: string, region?: string} $params ISO 4217 codes
     * @return array the matching exchange rates
     * @throws NombaException from/to is not a supported currency pair, or the call failed.
     */
    public function exchangeRates(array $params): array
    {
        return $this->client->request('GET', '/v1/global-payout/exchange-rates', query: $params)['rates'] ?? [];
    }

    /**
     * POST /v1/global-payout/money/convert. A calculation only; no money moves.
     *
     * @param array{amount: int|float, currency: string, destinationCurrency: string, transactionType: string} $params
     * @return array|null the converted amount and rate used
     * @throws NombaException currency/destinationCurrency is not a supported pair, or the call failed.
     */
    public function convert(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/global-payout/money/convert', body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * GET /v1/global-payout/bank/providers
     *
     * @param array{isMobileMoney?: bool, countryIsoCode?: string} $params
     * @return array|null the matching institution providers
     * @throws NombaException the call failed.
     */
    public function institutionProviders(array $params = []): ?array
    {
        return $this->client->request('GET', '/v1/global-payout/bank/providers', query: $params);
    }

    /**
     * GET /v1/global-payout/payment-methods. Include destinationCountryIsoCode to get the corridor's exact
     * requiredFields and optionalFields.
     *
     * @param array{destinationCountryIsoCode?: string, destinationCurrency?: string, code?: string, name?: string} $params
     * @return array|null the matching payment methods
     * @throws NombaException the call failed.
     */
    public function paymentMethods(array $params = []): ?array
    {
        return $this->client->request('GET', '/v1/global-payout/payment-methods', query: $params);
    }

    /**
     * POST /v1/global-payout/transfer/authorize. Sends money cross-border. Which fields are required depends
     * on the payment method and corridor; see paymentMethods.
     *
     * @param array{idempotencyKey?: string, amount: int|float, sourceCurrency: string, destinationCurrency: string, receiverName: string, sourceCountryIsoCode: string, destinationCountryIsoCode: string, paymentMethod: string, accountType: 'INDIVIDUAL'|'CORPORATE', accountNumber?: string, institutionCode?: string, institutionName?: string, bankAccountType?: 'CHECKING'|'SAVINGS', purposeOfPayment?: string, narration?: string, lockedExchangeRateId?: string, bankAddress?: string, bankCity?: string, bankState?: string, bankZipCode?: string, beneficiary?: array} $params
     *        Must include idempotencyKey (or pass it as $idempotencyKey) — the SDK never generates one for you, to prevent double disbursement.
     * @return array|null the transfer result
     * @throws IdempotencyKeyAbsentException idempotencyKey is missing or empty.
     * @throws NombaException the transfer was rejected (4xx), e.g. insufficient balance or a missing corridor-specific field.
     * @throws OutcomeUnknownException a timeout, network error or 5xx left the transfer's outcome unknown; retry with the exception's idempotencyKey once confirmed via getTransaction.
     */
    public function authorizeTransfer(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->authorize('/v1/global-payout/transfer/authorize', $params, $idempotencyKey);
    }

    /**
     * POST /v1/global-payout/exchange/authorize. Moves money between your own wallets in different currencies.
     *
     * @param array{idempotencyKey?: string, amount: int|float, sourceCurrency: string, destinationCurrency: string, senderName: string, receiverName: string, sourceCountryIsoCode: string, destinationCountryIsoCode: string, narration?: string, lockedExchangeRateId?: string} $params
     *        Must include idempotencyKey (or pass it as $idempotencyKey) — the SDK never generates one for you, to prevent double disbursement.
     * @return array|null the exchange result
     * @throws IdempotencyKeyAbsentException idempotencyKey is missing or empty.
     * @throws NombaException the exchange was rejected (4xx), e.g. insufficient balance in sourceCurrency.
     * @throws OutcomeUnknownException a timeout, network error or 5xx left the exchange's outcome unknown; retry with the exception's idempotencyKey once confirmed via getTransaction.
     */
    public function authorizeExchange(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->authorize('/v1/global-payout/exchange/authorize', $params, $idempotencyKey);
    }

    /**
     * GET /v1/global-payout/transactions/{transactionId}, with a wtTransactionId.
     *
     * @return array|null the matching transaction
     * @throws NombaException $transactionId does not match a transaction, or the call failed.
     */
    public function getTransaction(string $transactionId): ?array
    {
        return $this->client->request('GET', '/v1/global-payout/transactions/' . Util::pathId($transactionId));
    }

    // One key in the body (the one the API dedupes on) and the header, so OutcomeUnknownException reports it.
    private function authorize(string $path, array $params, ?string $idempotencyKey): ?array
    {
        $key = Util::requireKey($path, $params['idempotencyKey'] ?? null, $idempotencyKey);
        return $this->client->request('POST', $path, body: array_merge($params, ['idempotencyKey' => $key]), idempotencyKey: $key);
    }
}
