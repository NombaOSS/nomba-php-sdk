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
 * Electricity bill lookup (v1): disco listing and meter lookup, no payment endpoint. Pay with
 * Nomba\Bills\V2\Electricity.
 *
 * @see https://developer.nomba.com/docs/api-reference/bills
 */
final class BillElectricity
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * GET /v1/bill/electricity/discos. The spec types the data as one object; the guide shows a list.
     *
     * @return list<array{id: string, name: string}>|null pass id as disco
     * @throws NombaException the call failed.
     */
    public function getElectricityProviders(): ?array
    {
        return $this->client->request('GET', '/v1/bill/electricity/discos');
    }

    /**
     * GET /v1/bill/electricity/lookup. Returns the customer's name. Validate a meter before paying it with
     * Nomba\Bills\V2\Electricity::payElectricity.
     *
     * @param array{disco: string, customerId: string} $params disco from getElectricityProviders
     * @return string|null the customer's name on the meter
     * @throws NombaException the meter number is invalid or not found, or the call failed.
     */
    public function lookupMeter(array $params): ?string
    {
        return $this->client->request('GET', '/v1/bill/electricity/lookup', query: $params);
    }
}
