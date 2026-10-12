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

namespace Nomba\Resources\V1;

use Nomba\Nomba;

/**
 * Cable TV plan listing and smartcard lookup (v1), no payment endpoint. Pay with
 * Nomba\Resources\V2\Cable.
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
     * @return list<array{subScriptionType: string, amount: int|float}>
     */
    public function getCablePlans(string $cableTvType): ?array
    {
        return $this->client->request('GET', '/v1/bill/cableTvProduct', query: ['cableTvType' => $cableTvType]);
    }

    /**
     * GET /v1/bill/cable/lookup. Returns the customer's name. The PHP SDK previously called this
     * /v1/bill/cabletv/lookup; nomba-node-sdk's tested source uses /v1/bill/cable/lookup (see CORRECTIONS.md).
     *
     * @param array{cableTvType: string, customerId: string} $params
     */
    public function lookupCustomer(array $params): ?string
    {
        return $this->client->request('GET', '/v1/bill/cable/lookup', query: $params);
    }
}
