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

namespace Nomba\VirtualAccounts\V1;

use Nomba\Nomba;
use Nomba\NombaException;
use Nomba\Util;

/**
 * Virtual accounts: dedicated account numbers that collect funds into the parent or a sub account.
 *
 * @see https://developer.nomba.com/docs/api-reference/virtual-accounts
 */
final class VirtualAccounts
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * POST /v1/accounts/virtual. Creates a virtual account that collects into the parent account.
     *
     * @param array{accountRef: string, accountName: string, currency?: 'NGN', bvn?: string, nin?: string, expiryDate?: string, expectedAmount?: int|float} $params
     *        accountRef 16 to 64 chars; accountName 8 to 64; bvn defaults to the parent's; nin is 11 digits;
     *        expiryDate e.g. "2026-01-30 12:15:00", omit for a permanent account; expectedAmount makes it accept only that amount.
     * @return array|null the created virtual account, including its account number
     * @throws NombaException accountRef is already in use, or the call failed.
     */
    public function create(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/accounts/virtual', body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/accounts/virtual/{subAccountId}. Funds are collected in that sub account.
     *
     * @return array|null the created virtual account, including its account number
     * @throws NombaException $subAccountId is not one of your sub accounts, accountRef is already in use, or the call failed.
     */
    public function createForSubAccount(string $subAccountId, array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/accounts/virtual/' . Util::pathId($subAccountId), body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * GET /v1/accounts/virtual/{identifier}. identifier is the accountRef or the virtual account number.
     *
     * @return array|null the virtual account's details
     * @throws NombaException $identifier does not match a virtual account, or the call failed.
     */
    public function get(string $identifier): ?array
    {
        return $this->client->request('GET', '/v1/accounts/virtual/' . Util::pathId($identifier));
    }

    /**
     * PUT /v1/accounts/virtual/{identifier}. identifier is the accountRef or the 10 digit account number.
     *
     * @param array{newAccountRef?: string, accountName?: string, expectedAmount?: string} $params expectedAmount is a decimal string, e.g. "100.0"
     * @return array{updated: bool}|null
     * @throws NombaException $identifier does not match a virtual account, newAccountRef is already in use, or the call failed.
     */
    public function update(string $identifier, array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('PUT', '/v1/accounts/virtual/' . Util::pathId($identifier), body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * DELETE /v1/accounts/virtual/{identifier}. Stops the account accepting payments.
     *
     * @return array{expired: bool}|null
     * @throws NombaException $identifier does not match a virtual account, or the call failed.
     */
    public function expire(string $identifier, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('DELETE', '/v1/accounts/virtual/' . Util::pathId($identifier), idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/accounts/virtual/list. One page of virtual accounts matching $filter.
     *
     * @param array{accountName?: string, accountRef?: string, bvn?: string, bankAccountNumber?: string, dateCreatedFrom?: string, dateCreatedTo?: string, expired?: bool, resourceAcquired?: bool} $filter
     * @param array{limit?: int, cursor?: string} $page
     * @return array{results: array, cursor: string}|null cursor is "" on the last page
     * @throws NombaException the call failed.
     */
    public function list(array $filter = [], array $page = []): ?array
    {
        return $this->client->request('POST', '/v1/accounts/virtual/list', query: Util::pageQuery($page), body: $filter);
    }

    /**
     * Every matching virtual account, across all pages. Starts at $page['cursor'] if given.
     *
     * @return \Generator<array> yields each page's results lazily, fetching the next page only once consumed
     * @throws NombaException a page's fetch failed.
     */
    public function iterate(array $filter = [], array $page = []): \Generator
    {
        return Util::paginate(fn (?string $cursor) => $this->list($filter, $cursor ? array_merge($page, ['cursor' => $cursor]) : $page));
    }
}
