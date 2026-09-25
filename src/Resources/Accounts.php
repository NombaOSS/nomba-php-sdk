<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 Nomba. All rights reserved.
 *
 * This software is the confidential and proprietary information of Nomba.
 * You shall not disclose such Confidential Information and shall use it only
 * in accordance with the terms of the license agreement you entered into with
 * Nomba.
 * 
 * @package Nomba\SDK
 * @author Nomba <support@nomba.com>
 * @license MIT
 * @version 1.0.0
 * @link https://developer.nomba.com
 * @since 1.0.0
 * @category Nomba
 * @copyright 2026 Nomba
 */

namespace Nomba\Resources;

use Nomba\Nomba;
use Nomba\Util;

/** @see https://developer.nomba.com/docs/api-reference/accounts */
final class Accounts
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /** GET /v1/accounts/parent */
    public function getParentAccount(): ?array
    {
        return $this->client->request('GET', '/v1/accounts/parent');
    }

    /** GET /v1/accounts/balance. amount is a decimal string, e.g. "281946.0". */
    public function getParentBalance(): ?array
    {
        return $this->client->request('GET', '/v1/accounts/balance');
    }

    /**
     * GET /v1/accounts/sub-account-details
     *
     * @param array{accountId?: string, accountRef?: string} $lookup
     */
    public function getSubAccount(array $lookup = []): ?array
    {
        return $this->client->request('GET', '/v1/accounts/sub-account-details', query: $lookup);
    }

    /** GET /v1/accounts/{subAccountId}/balance */
    public function getSubAccountBalance(string $subAccountId): ?array
    {
        return $this->client->request('GET', '/v1/accounts/' . Util::pathId($subAccountId) . '/balance');
    }

    /**
     * GET /v1/accounts/terminals
     *
     * @param array{limit?: int, cursor?: string, terminalId?: string, serialNumber?: string, terminalLabel?: string, merchantName?: string} $params
     * @return array{results: array, cursor: string} cursor is "" on the last page
     */
    public function listParentTerminals(array $params = []): ?array
    {
        return $this->client->request('GET', '/v1/accounts/terminals', query: Util::pageQuery($params));
    }

    /** GET /v1/accounts/{accountId}/terminals */
    public function listSubAccountTerminals(string $accountId, array $params = []): ?array
    {
        return $this->client->request(
            'GET',
            '/v1/accounts/' . Util::pathId($accountId) . '/terminals',
            query: Util::pageQuery($params),
        );
    }

    /** Every terminal of the parent account, across all pages. Starts at $params['cursor'] if given. */
    public function iterateParentTerminals(array $params = []): \Generator
    {
        return Util::paginate(fn (?string $cursor) => $this->listParentTerminals($cursor ? array_merge($params, ['cursor' => $cursor]) : $params));
    }

    /** Every terminal of a sub account, across all pages. Starts at $params['cursor'] if given. */
    public function iterateSubAccountTerminals(string $accountId, array $params = []): \Generator
    {
        return Util::paginate(fn (?string $cursor) => $this->listSubAccountTerminals($accountId, $cursor ? array_merge($params, ['cursor' => $cursor]) : $params));
    }
}
