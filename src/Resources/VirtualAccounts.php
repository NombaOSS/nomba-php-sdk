<?php

declare(strict_types=1);

namespace Nomba\Resources;

use Nomba\Nomba;
use Nomba\Util;

final class VirtualAccounts
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * POST /v1/accounts/virtual
     *
     * @param array{accountRef: string, accountName: string, currency?: 'NGN', bvn?: string, nin?: string, expiryDate?: string, expectedAmount?: int|float} $params
     *        accountRef 16 to 64 chars; accountName 8 to 64; bvn defaults to the parent's; nin is 11 digits;
     *        expiryDate e.g. "2026-01-30 12:15:00", omit for a permanent account; expectedAmount makes it accept only that amount.
     */
    public function create(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/accounts/virtual', body: $params, idempotencyKey: $idempotencyKey);
    }

    /** POST /v1/accounts/virtual/{subAccountId}. Funds are collected in that sub account. */
    public function createForSubAccount(string $subAccountId, array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/accounts/virtual/' . Util::pathId($subAccountId), body: $params, idempotencyKey: $idempotencyKey);
    }

    /** GET /v1/accounts/virtual/{identifier}. identifier is the accountRef or the virtual account number. */
    public function get(string $identifier): ?array
    {
        return $this->client->request('GET', '/v1/accounts/virtual/' . Util::pathId($identifier));
    }

    /**
     * PUT /v1/accounts/virtual/{identifier}. identifier is the accountRef or the 10 digit account number.
     *
     * @param array{newAccountRef?: string, accountName?: string, expectedAmount?: string} $params expectedAmount is a decimal string, e.g. "100.0"
     * @return array{updated: bool}
     */
    public function update(string $identifier, array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('PUT', '/v1/accounts/virtual/' . Util::pathId($identifier), body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * DELETE /v1/accounts/virtual/{identifier}. Stops the account accepting payments.
     *
     * @return array{expired: bool}
     */
    public function expire(string $identifier, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('DELETE', '/v1/accounts/virtual/' . Util::pathId($identifier), idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/accounts/virtual/list
     *
     * @param array{accountName?: string, accountRef?: string, bvn?: string, bankAccountNumber?: string, dateCreatedFrom?: string, dateCreatedTo?: string, expired?: bool, resourceAcquired?: bool} $filter
     * @param array{limit?: int, cursor?: string} $page
     */
    public function list(array $filter = [], array $page = []): ?array
    {
        return $this->client->request('POST', '/v1/accounts/virtual/list', query: Util::pageQuery($page), body: $filter);
    }

    /** Every matching virtual account, across all pages. Starts at $page['cursor'] if given. */
    public function iterate(array $filter = [], array $page = []): \Generator
    {
        return Util::paginate(fn (?string $cursor) => $this->list($filter, $cursor ? array_merge($page, ['cursor' => $cursor]) : $page));
    }
}
