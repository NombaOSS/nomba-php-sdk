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

namespace Nomba\Accounts\V1;

use Nomba\Nomba;
use Nomba\NombaException;
use Nomba\Util;

/**
 * Parent and sub-account details, balances, and the terminals assigned to each.
 *
 * @see https://developer.nomba.com/docs/api-reference/accounts
 */
final class Accounts
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * GET /v1/accounts/parent. Your business's own account profile.
     *
     * @return array{accountId: string, accountName: string, accountNumber: string, ...}|null the parent account's profile
     * @throws NombaException the call failed, e.g. the credentials are invalid.
     */
    public function getParentAccount(): ?array
    {
        return $this->client->request('GET', '/v1/accounts/parent');
    }

    /**
     * GET /v1/accounts/balance.
     *
     * @return array{accountBalance: string, ...}|null amount is a decimal string, e.g. "281946.0"
     * @throws NombaException the call failed.
     */
    public function getParentBalance(): ?array
    {
        return $this->client->request('GET', '/v1/accounts/balance');
    }

    /**
     * GET /v1/accounts/sub-account-details. Give either field to identify the sub account.
     *
     * @param array{accountId?: string, accountRef?: string} $lookup
     * @return array|null the sub account's profile
     * @throws NombaException neither field identifies a sub account, or the call failed.
     */
    public function getSubAccount(array $lookup = []): ?array
    {
        return $this->client->request('GET', '/v1/accounts/sub-account-details', query: $lookup);
    }

    /**
     * GET /v1/accounts/{subAccountId}/balance
     *
     * @return array|null the sub account's balance
     * @throws NombaException $subAccountId is not one of your sub accounts, or the call failed.
     */
    public function getSubAccountBalance(string $subAccountId): ?array
    {
        return $this->client->request('GET', '/v1/accounts/' . Util::pathId($subAccountId) . '/balance');
    }

    /**
     * GET /v1/accounts/terminals. One page of the parent account's assigned terminals.
     *
     * @param array{limit?: int, cursor?: string, terminalId?: string, serialNumber?: string, terminalLabel?: string, merchantName?: string} $params
     * @return array{results: array, cursor: string}|null cursor is "" on the last page
     * @throws NombaException the call failed.
     */
    public function listParentTerminals(array $params = []): ?array
    {
        return $this->client->request('GET', '/v1/accounts/terminals', query: Util::pageQuery($params));
    }

    /**
     * GET /v1/accounts/{accountId}/terminals. One page of a sub account's assigned terminals.
     *
     * @return array{results: array, cursor: string}|null cursor is "" on the last page
     * @throws NombaException $accountId is not one of your sub accounts, or the call failed.
     */
    public function listSubAccountTerminals(string $accountId, array $params = []): ?array
    {
        return $this->client->request(
            'GET',
            '/v1/accounts/' . Util::pathId($accountId) . '/terminals',
            query: Util::pageQuery($params),
        );
    }

    /**
     * Every terminal of the parent account, across all pages. Starts at $params['cursor'] if given.
     *
     * @return \Generator<array> yields each page's results lazily, fetching the next page only once consumed
     * @throws NombaException a page's fetch failed.
     */
    public function iterateParentTerminals(array $params = []): \Generator
    {
        return Util::paginate(fn (?string $cursor) => $this->listParentTerminals($cursor ? array_merge($params, ['cursor' => $cursor]) : $params));
    }

    /**
     * Every terminal of a sub account, across all pages. Starts at $params['cursor'] if given.
     *
     * @return \Generator<array> yields each page's results lazily, fetching the next page only once consumed
     * @throws NombaException $accountId is not one of your sub accounts, or a page's fetch failed.
     */
    public function iterateSubAccountTerminals(string $accountId, array $params = []): \Generator
    {
        return Util::paginate(fn (?string $cursor) => $this->listSubAccountTerminals($accountId, $cursor ? array_merge($params, ['cursor' => $cursor]) : $params));
    }
}
