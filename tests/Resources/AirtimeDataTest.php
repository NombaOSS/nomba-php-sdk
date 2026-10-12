<?php

declare(strict_types=1);

namespace Nomba\Tests\Resources;

use Nomba\NombaException;
use Nomba\UnconfirmedOutcomeException;
use Nomba\Tests\TestCase;

final class AirtimeDataTest extends TestCase
{
    private const AIRTIME = ['amount' => 200, 'phoneNumber' => '08055441122', 'network' => 'GLO', 'merchantTxRef' => 'tx-1'];

    public function testDataPlansPutsTheTelcoInThePath(): void
    {
        $this->nomba->airtimeData->dataPlans('mtn');
        $this->assertSame(['GET', 'https://api.nomba.com/v1/bill/data-plan/mtn'], [$this->api()['method'], $this->api()['url']]);
    }

    public function testBuyAirtimePostsKeyedByMerchantTxRef(): void
    {
        $this->nomba->airtimeData->buyAirtime(self::AIRTIME);
        $call = $this->api();
        $this->assertSame(['https://api.nomba.com/v1/bill/topup', 'POST', 'tx-1', self::AIRTIME], [$call['url'], $call['method'], $call['key'], $call['body']]);
    }

    public function testBuyAirtimeTreatsThe202ProcessingResponseAsPending(): void
    {
        $this->queue[] = self::ok(['status' => 'Processing...', 'amount' => '50'], '202');
        $e = self::thrown(fn () => $this->nomba->airtimeData->buyAirtime(self::AIRTIME));
        $this->assertInstanceOf(UnconfirmedOutcomeException::class, $e);
    }

    public function testBuyAirtimeRunsOnPendingForA202InsteadOfThrowing(): void
    {
        $this->queue[] = self::ok(['status' => 'Processing...', 'amount' => '50'], '202');
        $result = $this->nomba->airtimeData->buyAirtime(self::AIRTIME, ['onPending' => fn ($data) => $data]);
        $this->assertSame('Processing...', $result['status']);
    }

    public function testBuyDataPostsTheProductId(): void
    {
        $params = ['productId' => 'mtn47', 'phoneNumber' => '08055441122', 'network' => 'MTN', 'merchantTxRef' => 'tx-2'];
        $this->nomba->airtimeData->buyData($params, 'k');
        $call = $this->api();
        $this->assertSame(['https://api.nomba.com/v1/bill/data', 'POST', 'k', $params], [$call['url'], $call['method'], $call['key'], $call['body']]);
    }

    public function testBuyDataDoesNotAccept202(): void
    {
        $this->queue[] = self::ok([], '202');
        $e = self::thrown(fn () => $this->nomba->airtimeData->buyData(['productId' => 'p', 'phoneNumber' => '08055441122', 'network' => 'MTN', 'merchantTxRef' => 't']));
        $this->assertInstanceOf(NombaException::class, $e);
    }
}
