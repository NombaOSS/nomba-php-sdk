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

namespace Nomba\AirtimeData\V1;

use Nomba\Nomba;
use Nomba\NombaException;
use Nomba\Util;

/**
 * Data bundle plans (v1): lookup only, no purchase endpoint. Buy with Nomba\AirtimeData\V2\Data.
 *
 * @see https://developer.nomba.com/docs/products/airtime-and-data
 */
final class BillData
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * GET /v1/bill/data-plan/{telco}
     *
     * @return list<array{amount: int|float, plan: string, productId: string}>|null pass productId to Nomba\AirtimeData\V2\Data::buyData
     * @throws NombaException $telco is not a recognized network, or the call failed.
     */
    public function getDataPlans(string $telco): ?array
    {
        return $this->client->request('GET', '/v1/bill/data-plan/' . Util::pathId($telco));
    }
}
