<?php

declare(strict_types=1);

namespace Nomba\Tests\Resources\V2;

use Nomba\UnconfirmedOutcomeException;
use Nomba\Tests\TestCase;

final class CableTest extends TestCase
{
    private const PARAMS = ['cableTvType' => 'gotv', 'merchantTxRef' => 'tx-1', 'payerName' => 'Ada Obi', 'amount' => 500, 'customerId' => '123'];

    public function testSubscribeCableTvPostsToV2AndKeysByMerchantTxRef(): void
    {
        $this->queue[] = self::ok(['id' => 'x', 'status' => 'SUCCESS'], '200');
        $result = $this->nomba->cable->subscribeCableTv(self::PARAMS);
        $call = $this->api();
        $this->assertSame(['https://api.nomba.com/v2/bill/cabletv', 'POST', 'tx-1', self::PARAMS], [$call['url'], $call['method'], $call['key'], $call['body']]);
        $this->assertSame(['id' => 'x', 'status' => 'SUCCESS'], $result);
    }

    public function testSubscribeCableTvFromSubAccountUsesThePath(): void
    {
        $this->nomba->cable->subscribeCableTvFromSubAccount('sub-1', self::PARAMS);
        $this->assertSame('https://api.nomba.com/v2/bill/cabletv/sub-1', $this->api()['url']);
    }

    public function testCode201ThrowsUnconfirmedByDefault(): void
    {
        $this->queue[] = [201, '{"code":"201","description":"PROCESSING","data":{"status":"PENDING_BILLING"}}'];
        $this->assertInstanceOf(UnconfirmedOutcomeException::class, self::thrown(fn () => $this->nomba->cable->subscribeCableTv(self::PARAMS)));
    }

    public function testBadPathIdsAreRejected(): void
    {
        $this->assertRejectsBadIds(fn ($id) => $this->nomba->cable->subscribeCableTvFromSubAccount($id, self::PARAMS));
    }
}
