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
 * Betting provider listing and customer-id lookup (v1), no payment endpoint. Pay with
 * Nomba\Resources\V2\Betting.
 *
 * @see https://developer.nomba.com/docs/api-reference/bills
 */
final class BillBetting
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /** GET /v1/bill/betting/providers. Pass id as providerId / bettingProvider. */
    public function getBettingProviders(): ?array
    {
        return $this->client->request('GET', '/v1/bill/betting/providers');
    }

    /**
     * GET /v1/bill/betting/lookup. Returns the customer's name.
     *
     * @param array{providerId: string, customerId: string} $params
     */
    public function lookupCustomer(array $params): ?string
    {
        return $this->client->request('GET', '/v1/bill/betting/lookup', query: $params);
    }
}
