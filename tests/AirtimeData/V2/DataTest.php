<?php

declare(strict_types=1);

namespace Nomba\Tests\AirtimeData\V2;

use Nomba\UnconfirmedOutcomeException;
use Nomba\Tests\TestCase;

final class DataTest extends TestCase
{
    private const PARAMS = ['productId' => 'mtn47', 'phoneNumber' => '08055441122', 'network' => 'MTN', 'merchantTxRef' => 'tx-1'];

    public function testBuyDataPostsToV2AndKeysByMerchantTxRef(): void
    {
        $this->queue[] = self::ok(['id' => 'x', 'status' => 'SUCCESS'], '200');
        $result = $this->nomba->data->buyData(self::PARAMS);
        $call = $this->api();
        $this->assertSame(['https://api.nomba.com/v2/bill/data', 'POST', 'tx-1', self::PARAMS], [$call['url'], $call['method'], $call['key'], $call['body']]);
        $this->assertSame(['id' => 'x', 'status' => 'SUCCESS'], $result);
    }

    public function testBuyDataFromSubAccountUsesThePath(): void
    {
        $this->nomba->data->buyDataFromSubAccount('sub-1', self::PARAMS);
        $this->assertSame('https://api.nomba.com/v2/bill/data/sub-1', $this->api()['url']);
    }

    public function testCode201ThrowsUnconfirmedByDefault(): void
    {
        $this->queue[] = [201, '{"code":"201","description":"PROCESSING","data":{"status":"PENDING_BILLING"}}'];
        $this->assertInstanceOf(UnconfirmedOutcomeException::class, self::thrown(fn () => $this->nomba->data->buyData(self::PARAMS)));
    }

    public function testBadPathIdsAreRejected(): void
    {
        $this->assertRejectsBadIds(fn ($id) => $this->nomba->data->buyDataFromSubAccount($id, self::PARAMS));
    }
}
