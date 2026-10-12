<?php

declare(strict_types=1);

namespace Nomba\Tests\Resources\V2;

use Nomba\UnconfirmedOutcomeException;
use Nomba\Tests\TestCase;

final class BettingTest extends TestCase
{
    private const PARAMS = ['bettingProvider' => 'betnaija', 'merchantTxRef' => 'tx-1', 'phoneNumber' => '08055441122', 'payerName' => 'Ada Obi', 'amount' => 500, 'customerId' => '123'];

    public function testPayBettingPostsToV2AndKeysByMerchantTxRef(): void
    {
        $this->queue[] = self::ok(['id' => 'x', 'status' => 'SUCCESS'], '200');
        $result = $this->nomba->betting->payBetting(self::PARAMS);
        $call = $this->api();
        $this->assertSame(['https://api.nomba.com/v2/bill/betting', 'POST', 'tx-1', self::PARAMS], [$call['url'], $call['method'], $call['key'], $call['body']]);
        $this->assertSame(['id' => 'x', 'status' => 'SUCCESS'], $result);
    }

    public function testPayBettingFromSubAccountUsesThePath(): void
    {
        $this->nomba->betting->payBettingFromSubAccount('sub-1', self::PARAMS);
        $this->assertSame('https://api.nomba.com/v2/bill/betting/sub-1', $this->api()['url']);
    }

    public function testCode201ThrowsUnconfirmedByDefault(): void
    {
        $this->queue[] = [201, '{"code":"201","description":"PROCESSING","data":{"status":"PENDING_BILLING"}}'];
        $this->assertInstanceOf(UnconfirmedOutcomeException::class, self::thrown(fn () => $this->nomba->betting->payBetting(self::PARAMS)));
    }

    public function testBadPathIdsAreRejected(): void
    {
        $this->assertRejectsBadIds(fn ($id) => $this->nomba->betting->payBettingFromSubAccount($id, self::PARAMS));
    }
}
