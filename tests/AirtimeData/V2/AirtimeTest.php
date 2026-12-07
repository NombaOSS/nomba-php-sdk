<?php

declare(strict_types=1);

namespace Nomba\Tests\AirtimeData\V2;

use Nomba\UnconfirmedOutcomeException;
use Nomba\Tests\TestCase;

final class AirtimeTest extends TestCase
{
    private const PARAMS = ['amount' => 200, 'phoneNumber' => '08055441122', 'network' => 'GLO', 'merchantTxRef' => 'tx-1'];

    public function testBuyAirtimePostsToV2TopupAndKeysByMerchantTxRef(): void
    {
        $this->queue[] = self::ok(['id' => 'x', 'status' => 'SUCCESS'], '200');
        $result = $this->nomba->airtime->buyAirtime(self::PARAMS);
        $call = $this->api();
        $this->assertSame(['https://api.nomba.com/v2/bill/topup', 'POST', 'tx-1', self::PARAMS], [$call['url'], $call['method'], $call['key'], $call['body']]);
        $this->assertSame(['id' => 'x', 'status' => 'SUCCESS'], $result);
    }

    public function testBuyAirtimeFromSubAccountUsesThePath(): void
    {
        $this->nomba->airtime->buyAirtimeFromSubAccount('sub-1', self::PARAMS);
        $this->assertSame('https://api.nomba.com/v2/bill/topup/sub-1', $this->api()['url']);
    }

    public function testCode201ThrowsUnconfirmedByDefault(): void
    {
        $this->queue[] = [201, '{"code":"201","description":"PROCESSING","data":{"status":"PENDING_BILLING"}}'];
        $this->assertInstanceOf(UnconfirmedOutcomeException::class, self::thrown(fn () => $this->nomba->airtime->buyAirtime(self::PARAMS)));
    }

    public function testBadPathIdsAreRejected(): void
    {
        $this->assertRejectsBadIds(fn ($id) => $this->nomba->airtime->buyAirtimeFromSubAccount($id, self::PARAMS));
    }
}
