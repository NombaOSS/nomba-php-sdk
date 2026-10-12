<?php

declare(strict_types=1);

namespace Nomba\Tests\Resources\V1;

use Nomba\Tests\TestCase;

final class BillBettingTest extends TestCase
{
    public function testGetBettingProvidersCallsProviders(): void
    {
        $this->nomba->billBetting->getBettingProviders();
        $this->assertSame(['GET', 'https://api.nomba.com/v1/bill/betting/providers'], [$this->api()['method'], $this->api()['url']]);
    }

    public function testLookupCustomerSendsParamsAsQuery(): void
    {
        $this->queue[] = self::ok('Ada Obi');
        $this->assertSame('Ada Obi', $this->nomba->billBetting->lookupCustomer(['providerId' => 'betnaija', 'customerId' => '123']));
        $this->assertSame('https://api.nomba.com/v1/bill/betting/lookup?providerId=betnaija&customerId=123', $this->api()['url']);
    }
}
