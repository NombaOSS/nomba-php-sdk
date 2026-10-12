<?php

declare(strict_types=1);

namespace Nomba\Tests\Resources\V1;

use Nomba\Tests\TestCase;

final class BillCableTest extends TestCase
{
    public function testGetCablePlansSendsCableTvTypeAsQuery(): void
    {
        $this->nomba->billCable->getCablePlans('dstv');
        $this->assertSame('https://api.nomba.com/v1/bill/cableTvProduct?cableTvType=dstv', $this->api()['url']);
    }

    public function testLookupCustomerCallsCableLookupNotCabletvLookup(): void
    {
        $this->queue[] = self::ok('Ada Obi');
        $this->assertSame('Ada Obi', $this->nomba->billCable->lookupCustomer(['cableTvType' => 'gotv', 'customerId' => '123']));
        $this->assertSame('https://api.nomba.com/v1/bill/cable/lookup?cableTvType=gotv&customerId=123', $this->api()['url']);
    }
}
