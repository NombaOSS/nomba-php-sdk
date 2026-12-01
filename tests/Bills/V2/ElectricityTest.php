<?php

declare(strict_types=1);

namespace Nomba\Tests\Bills\V2;

use Nomba\NombaException;
use Nomba\UnconfirmedOutcomeException;
use Nomba\Tests\TestCase;

final class ElectricityTest extends TestCase
{
    private const PARAMS = ['disco' => 'enugu', 'merchantTxRef' => 'tx-1', 'payerName' => 'Ada Obi', 'amount' => 500, 'customerId' => '123', 'meterType' => 'PREPAID'];

    public function testPayElectricityPostsToV2AndKeysByMerchantTxRef(): void
    {
        $this->queue[] = self::ok(['id' => 'x', 'status' => 'SUCCESS'], '200');
        $result = $this->nomba->electricity->payElectricity(self::PARAMS);
        $call = $this->api();
        $this->assertSame(['https://api.nomba.com/v2/bill/electricity', 'POST', 'tx-1', self::PARAMS], [$call['url'], $call['method'], $call['key'], $call['body']]);
        $this->assertSame(['id' => 'x', 'status' => 'SUCCESS'], $result);
    }

    public function testPayElectricityFromSubAccountUsesThePath(): void
    {
        $this->nomba->electricity->payElectricityFromSubAccount('sub-1', self::PARAMS);
        $this->assertSame('https://api.nomba.com/v2/bill/electricity/sub-1', $this->api()['url']);
    }

    public function testCode201ThrowsUnconfirmedByDefault(): void
    {
        $this->queue[] = [201, '{"code":"201","description":"PROCESSING","data":{"status":"PENDING_BILLING"}}'];
        $e = self::thrown(fn () => $this->nomba->electricity->payElectricity(self::PARAMS));
        $this->assertInstanceOf(UnconfirmedOutcomeException::class, $e);
    }

    public function testCode201RunsOnPendingInsteadOfThrowing(): void
    {
        $this->queue[] = [201, '{"code":"201","description":"PROCESSING","data":{"status":"PENDING_BILLING"}}'];
        $result = $this->nomba->electricity->payElectricity(self::PARAMS, ['onPending' => fn ($data) => $data]);
        $this->assertSame(['status' => 'PENDING_BILLING'], $result);
    }

    public function testARealFailureStillThrows(): void
    {
        $this->queue[] = self::failed(400, '02', 'invalid meter number');
        $this->assertInstanceOf(NombaException::class, self::thrown(fn () => $this->nomba->electricity->payElectricity(self::PARAMS)));
    }

    public function testBadPathIdsAreRejected(): void
    {
        $this->assertRejectsBadIds(fn ($id) => $this->nomba->electricity->payElectricityFromSubAccount($id, self::PARAMS));
    }

    public function testAMissingMerchantTxRefIsGenerated(): void
    {
        $params = self::PARAMS;
        unset($params['merchantTxRef']);
        $this->nomba->electricity->payElectricity($params);
        $call = $this->api();
        $this->assertMatchesRegularExpression(self::UUID, $call['key']);
        $this->assertSame($call['key'], $call['body']['merchantTxRef']);
    }
}
