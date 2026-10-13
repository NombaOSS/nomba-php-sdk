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

namespace Nomba\Requery\V1;

use Nomba\Nomba;
use Nomba\NombaException;
use Nomba\Util;

/**
 * Single-transaction lookups: the way to confirm the true outcome of a call that threw
 * OutcomeUnknownException or UnconfirmedOutcomeException, or that a webhook hasn't arrived for yet. A lookup
 * needs at least one of transactionRef, merchantTxRef, orderReference (online checkout order reference) or
 * orderId (online checkout order id).
 *
 * @see https://developer.nomba.com/docs/api-reference/requery
 */
final class Requery
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * GET /v1/transactions/accounts/single. Looks up a transaction on the parent account.
     *
     * @param array{transactionRef?: string, merchantTxRef?: string, orderReference?: string, orderId?: string} $lookup
     * @return array|null the matching transaction
     * @throws NombaException $lookup matches no transaction, or the call failed.
     */
    public function fetchParentTransaction(array $lookup): ?array
    {
        return $this->client->request('GET', '/v1/transactions/accounts/single', query: $lookup);
    }

    /**
     * GET /v1/transactions/accounts/{subAccountId}/single. Looks up a transaction on a sub account.
     *
     * @return array|null the matching transaction
     * @throws NombaException $subAccountId is not one of your sub accounts, $lookup matches no transaction, or the call failed.
     */
    public function fetchSubAccountTransaction(string $subAccountId, array $lookup): ?array
    {
        return $this->client->request('GET', '/v1/transactions/accounts/' . Util::pathId($subAccountId) . '/single', query: $lookup);
    }

    /**
     * GET /v1/transactions/requery/{sessionId}. Use for transfers made through both parent and sub accounts.
     * Nomba-to-Nomba wallet transfers return no sessionId; use fetchParentTransaction or
     * fetchSubAccountTransaction for those instead.
     *
     * @return array|null the matching transaction
     * @throws NombaException $sessionId matches no transaction, or the call failed.
     */
    public function requeryBySession(string $sessionId): ?array
    {
        return $this->client->request('GET', '/v1/transactions/requery/' . Util::pathId($sessionId));
    }
}
