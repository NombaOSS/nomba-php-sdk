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

namespace Nomba\Bills\V1;

use Nomba\Nomba;
use Nomba\NombaException;

/**
 * Cable TV plan listing and smartcard lookup (v1), no payment endpoint. Pay with
 * Nomba\Bills\V2\Cable.
 *
 * @see https://developer.nomba.com/docs/api-reference/bills
 */
final class BillCable
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * GET /v1/bill/cableTvProduct. Documented in the guide only. The guide lists dstv, gotv, startimes and ShowMax.
     *
     * @return list<array{subScriptionType: string, amount: int|float}>|null
     * @throws NombaException $cableTvType is not a recognized provider, or the call failed.
     */
    public function getCablePlans(string $cableTvType): ?array
    {
        return $this->client->request('GET', '/v1/bill/cableTvProduct', query: ['cableTvType' => $cableTvType]);
    }

    /**
     * GET /v1/bill/cable/lookup. Returns the customer's name. The PHP SDK previously called this
     * /v1/bill/cabletv/lookup; nomba-node-sdk's tested source uses /v1/bill/cable/lookup (see CORRECTIONS.md).
     * Validate a smartcard before paying it with Nomba\Bills\V2\Cable::subscribeCableTv.
     *
     * @param array{cableTvType: string, customerId: string} $params
     * @return string|null the customer's name on the smartcard
     * @throws NombaException the smartcard number is invalid or not found, or the call failed.
     */
    public function lookupCustomer(array $params): ?string
    {
        return $this->client->request('GET', '/v1/bill/cable/lookup', query: $params);
    }
}
