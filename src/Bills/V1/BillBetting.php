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
 * Betting provider listing and customer-id lookup (v1), no payment endpoint. Pay with
 * Nomba\Bills\V2\Betting.
 *
 * @see https://developer.nomba.com/docs/api-reference/bills
 */
final class BillBetting
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * GET /v1/bill/betting/providers. Pass id as providerId / bettingProvider.
     *
     * @throws NombaException the call failed.
     */
    public function getBettingProviders(): ?array
    {
        return $this->client->request('GET', '/v1/bill/betting/providers');
    }

    /**
     * GET /v1/bill/betting/lookup. Returns the customer's name. Validate a customer id before paying it
     * with Nomba\Bills\V2\Betting::payBetting.
     *
     * @param array{providerId: string, customerId: string} $params providerId from getBettingProviders
     * @return string|null the customer's name on the betting account
     * @throws NombaException the customer id is invalid or not found, or the call failed.
     */
    public function lookupCustomer(array $params): ?string
    {
        return $this->client->request('GET', '/v1/bill/betting/lookup', query: $params);
    }
}
