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

namespace Nomba\Transactions\V1;

use Nomba\Nomba;
use Nomba\NombaException;
use Nomba\Util;

/**
 * Transaction history. Date params are UTC, e.g. dateFrom "2023-01-01T00:00:00", dateTo "2024-09-30T23:59:59".
 * List responses are { results, cursor }, cursor being "" on the last page.
 *
 * @see https://developer.nomba.com/docs/api-reference/transactions
 */
final class Transactions
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * GET /v1/transactions/bank. Credit/debit transactions on the parent account.
     *
     * @param array{limit?: int, cursor?: string, dateFrom?: string, dateTo?: string} $params
     * @return array{results: array, cursor: string}|null cursor is "" on the last page
     * @throws NombaException the call failed.
     */
    public function listBankTransactions(array $params = []): ?array
    {
        return $this->client->request('GET', '/v1/transactions/bank', query: Util::pageQuery($params));
    }

    /**
     * Every credit/debit transaction, across all pages. Starts at $params['cursor'] if given.
     *
     * @return \Generator<array> yields each page's results lazily, fetching the next page only once consumed
     * @throws NombaException a page's fetch failed.
     */
    public function iterateBankTransactions(array $params = []): \Generator
    {
        return Util::paginate(fn (?string $cursor) => $this->listBankTransactions($cursor ? array_merge($params, ['cursor' => $cursor]) : $params));
    }

    /**
     * GET /v1/transactions/virtual. Documented in the guide only. The response carries a cursor, but the
     * guide names no paging parameter, so only the first page is returned. Amounts come back as strings.
     *
     * @param array{accountNumber: string, dateFrom?: string, dateTo?: string} $params accountNumber is the virtual account number
     * @throws NombaException $params['accountNumber'] is not a virtual account number, or the call failed.
     */
    public function listVirtualAccountTransactions(array $params): ?array
    {
        $query = ['virtual_account' => $params['accountNumber']] + $params;
        unset($query['accountNumber']);
        return $this->client->request('GET', '/v1/transactions/virtual', query: $query);
    }

    /**
     * GET /v1/transactions/accounts
     *
     * @return array{results: array, cursor: string}|null cursor is "" on the last page
     * @throws NombaException the call failed.
     */
    public function listParentTransactions(array $params = []): ?array
    {
        return $this->client->request('GET', '/v1/transactions/accounts', query: Util::pageQuery($params));
    }

    /**
     * Every transaction on the parent account, across all pages. Starts at $params['cursor'] if given.
     *
     * @return \Generator<array> yields each page's results lazily, fetching the next page only once consumed
     * @throws NombaException a page's fetch failed.
     */
    public function iterateParentTransactions(array $params = []): \Generator
    {
        return Util::paginate(fn (?string $cursor) => $this->listParentTransactions($cursor ? array_merge($params, ['cursor' => $cursor]) : $params));
    }

    /**
     * GET /v1/transactions/accounts/{subAccountId}
     *
     * @return array{results: array, cursor: string}|null cursor is "" on the last page
     * @throws NombaException $subAccountId is not one of your sub accounts, or the call failed.
     */
    public function listSubAccountTransactions(string $subAccountId, array $params = []): ?array
    {
        return $this->client->request('GET', '/v1/transactions/accounts/' . Util::pathId($subAccountId), query: Util::pageQuery($params));
    }

    /**
     * Every transaction on a sub account, across all pages. Starts at $params['cursor'] if given.
     *
     * @return \Generator<array> yields each page's results lazily, fetching the next page only once consumed
     * @throws NombaException $subAccountId is not one of your sub accounts, or a page's fetch failed.
     */
    public function iterateSubAccountTransactions(string $subAccountId, array $params = []): \Generator
    {
        return Util::paginate(fn (?string $cursor) => $this->listSubAccountTransactions($subAccountId, $cursor ? array_merge($params, ['cursor' => $cursor]) : $params));
    }

    /**
     * POST /v1/transactions/accounts. Filter status is broader than a transaction's own: it includes
     * filter-only states like NEW and PENDING_PAYMENT.
     *
     * @param array{transactionRef?: string, status?: string, source?: string, type?: string, terminalId?: string, rrn?: string, merchantTxRef?: string, orderReference?: string, orderId?: string} $filter
     * @param array{limit?: int, cursor?: string, dateFrom?: string, dateTo?: string} $page
     * @return array{results: array, cursor: string}|null cursor is "" on the last page
     * @throws NombaException the call failed.
     */
    public function filterParentTransactions(array $filter = [], array $page = []): ?array
    {
        return $this->client->request('POST', '/v1/transactions/accounts', query: Util::pageQuery($page), body: $filter);
    }

    /**
     * Every parent transaction matching the filter, across all pages. Starts at $page['cursor'] if given.
     *
     * @return \Generator<array> yields each page's results lazily, fetching the next page only once consumed
     * @throws NombaException a page's fetch failed.
     */
    public function iterateFilteredParentTransactions(array $filter = [], array $page = []): \Generator
    {
        return Util::paginate(fn (?string $cursor) => $this->filterParentTransactions($filter, $cursor ? array_merge($page, ['cursor' => $cursor]) : $page));
    }

    /**
     * POST /v1/transactions/accounts/{subAccountId}
     *
     * @return array{results: array, cursor: string}|null cursor is "" on the last page
     * @throws NombaException $subAccountId is not one of your sub accounts, or the call failed.
     */
    public function filterSubAccountTransactions(string $subAccountId, array $filter = [], array $page = []): ?array
    {
        return $this->client->request('POST', '/v1/transactions/accounts/' . Util::pathId($subAccountId), query: Util::pageQuery($page), body: $filter);
    }

    /**
     * Every sub account transaction matching the filter, across all pages. Starts at $page['cursor'] if given.
     *
     * @return \Generator<array> yields each page's results lazily, fetching the next page only once consumed
     * @throws NombaException $subAccountId is not one of your sub accounts, or a page's fetch failed.
     */
    public function iterateFilteredSubAccountTransactions(string $subAccountId, array $filter = [], array $page = []): \Generator
    {
        return Util::paginate(fn (?string $cursor) => $this->filterSubAccountTransactions($subAccountId, $filter, $cursor ? array_merge($page, ['cursor' => $cursor]) : $page));
    }
}
