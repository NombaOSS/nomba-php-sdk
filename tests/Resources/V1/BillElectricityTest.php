<?php

declare(strict_types=1);

namespace Nomba\Tests\Resources\V1;

use Nomba\Tests\TestCase;

final class BillElectricityTest extends TestCase
{
    public function testGetElectricityProvidersCallsDiscos(): void
    {
        $this->nomba->billElectricity->getElectricityProviders();
        $this->assertSame(['GET', 'https://api.nomba.com/v1/bill/electricity/discos'], [$this->api()['method'], $this->api()['url']]);
    }

    public function testLookupMeterSendsParamsAsQuery(): void
    {
        $this->queue[] = self::ok('Ada Obi');
        $this->assertSame('Ada Obi', $this->nomba->billElectricity->lookupMeter(['disco' => 'enugu', 'customerId' => '123']));
        $this->assertSame('https://api.nomba.com/v1/bill/electricity/lookup?disco=enugu&customerId=123', $this->api()['url']);
    }
}
