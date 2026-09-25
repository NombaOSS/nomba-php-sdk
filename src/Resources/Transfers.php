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

namespace Nomba\Resources;

use Nomba\Nomba;
use Nomba\Util;

/**
 * Money movement. A call that throws a NombaException with a 4xx status was rejected and did nothing. Any other
 * failure (5xx, network error, timeout) leaves the outcome unknown: keep the same merchantTxRef, wait for the
 * webhook or requery, and never send the transfer again under a new reference.
 *
 * `status` is the only field guaranteed when the API answers 201 ("processing"): treat PENDING_BILLING as
 * pending, wait for the webhook or requery, and do not send the transfer again.
 *
 * @see https://developer.nomba.com/docs/api-reference/transfers
 */
final class Transfers
{
    // Body codes that are not errors for a transfer. "201" means "received, final outcome not known yet": the
    // guide says to treat it as pending and wait for the webhook, never to re-send with a new merchantTxRef.
    // The guide's 200 examples for bank transfers show code "200" rather than "00".
    private const OK_CODES = ['00', '200', '201'];

    public function __construct(private readonly Nomba $client)
    {
    }

    /** GET /v1/transfers/banks */
    public function listBanks(): ?array
    {
        return $this->client->request('GET', '/v1/transfers/banks');
    }

    /**
     * POST /v1/transfers/bank/lookup
     *
     * @param array{accountNumber: string, bankCode: string} $params
     * @return array{accountNumber?: string, accountName?: string}
     */
    public function lookupBankAccount(array $params): ?array
    {
        return $this->client->request('POST', '/v1/transfers/bank/lookup', body: $params);
    }

    /**
     * POST /v2/transfers/bank, from the parent account.
     *
     * @param array{amount: int|float, accountNumber: string, accountName: string, bankCode: string, merchantTxRef: string, senderName?: string, narration?: string} $params
     *        merchantTxRef is unique per transfer, and reused (never regenerated) when retrying a pending one.
     */
    public function bankTransfer(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->send('/v2/transfers/bank', $params, $idempotencyKey);
    }

    /** POST /v2/transfers/bank/{subAccountId}. You must ask Nomba to profile you for sub account transfers. */
    public function bankTransferFromSubAccount(string $subAccountId, array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->send('/v2/transfers/bank/' . Util::pathId($subAccountId), $params, $idempotencyKey);
    }

    /**
     * POST /v2/transfers/wallet, from the parent account to another Nomba account.
     *
     * @param array{amount: int|float, receiverAccountId: string, merchantTxRef: string, senderName?: string, narration?: string} $params
     */
    public function walletTransfer(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->send('/v2/transfers/wallet', $params, $idempotencyKey);
    }

    /** POST /v2/transfers/wallet/{subAccountId} */
    public function walletTransferFromSubAccount(string $subAccountId, array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->send('/v2/transfers/wallet/' . Util::pathId($subAccountId), $params, $idempotencyKey);
    }

    // The docs call merchantTxRef an idempotency key too, and it is stable across your own retries, so it is
    // the default X-Idempotent-key.
    // ponytail: unverified against the sandbox (accepted format and length); if the header rejects it, change only this.
    private function send(string $path, array $params, ?string $idempotencyKey): ?array
    {
        return $this->client->request('POST', $path, body: $params, okCodes: self::OK_CODES, idempotencyKey: $idempotencyKey ?? $params['merchantTxRef'] ?? null);
    }
}
