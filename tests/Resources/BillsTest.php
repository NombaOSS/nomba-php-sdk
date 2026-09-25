<?php

declare(strict_types=1);

namespace Nomba\Tests\Resources;

use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Tests\TestCase;

final class BillsTest extends TestCase
{
    private const ELECTRICITY = ['disco' => 'jed', 'merchantTxRef' => 'tx-1', 'payerName' => 'John Doe', 'amount' => 2000, 'customerId' => '123', 'meterType' => 'PREPAID'];

    public function testProviderAndPlanListsHitTheirPaths(): void
    {
        $this->nomba->bills->electricityProviders();
        $this->nomba->bills->bettingProviders();
        $this->nomba->bills->cableTvPlans('dstv');
        $this->assertSame([
            ['GET', 'https://api.nomba.com/v1/bill/electricity/discos'],
            ['GET', 'https://api.nomba.com/v1/bill/betting/providers'],
            ['GET', 'https://api.nomba.com/v1/bill/cableTvProduct?cableTvType=dstv'],
        ], array_map(fn ($c) => [$c['method'], $c['url']], $this->apiCalls()));
    }

    public function testLookupsSendTheirQueryAndReturnTheName(): void
    {
        array_push($this->queue, self::ok('John Doe'), self::ok('A'), self::ok('B'));
        $this->assertSame('John Doe', $this->nomba->bills->lookupElectricity(['disco' => 'phed', 'customerId' => '123']));
        $this->nomba->bills->lookupCableTv(['cableTvType' => 'gotv', 'customerId' => 'c1']);
        $this->nomba->bills->lookupBetting(['providerId' => 'bet9ja', 'customerId' => 'c2']);
        $this->assertSame([
            'https://api.nomba.com/v1/bill/electricity/lookup?disco=phed&customerId=123',
            'https://api.nomba.com/v1/bill/cabletv/lookup?cableTvType=gotv&customerId=c1',
            'https://api.nomba.com/v1/bill/betting/lookup?providerId=bet9ja&customerId=c2',
        ], array_column($this->apiCalls(), 'url'));
    }

    public function testPaymentsDefaultTheKeyToMerchantTxRef(): void
    {
        $this->nomba->bills->payElectricity(self::ELECTRICITY);
        $this->nomba->bills->subscribeCableTv(['cableTvType' => 'dstv', 'merchantTxRef' => 'tx-2', 'payerName' => 'John Doe', 'amount' => 19000, 'customerId' => 'c1']);
        $this->nomba->bills->payBetting(['bettingProvider' => 'bet9ja', 'merchantTxRef' => 'tx-3', 'phoneNumber' => '09012345678', 'payerName' => 'John Doe', 'amount' => 1000, 'customerId' => 'c2'], 'override');
        $first = $this->api(0);
        $this->assertSame(['https://api.nomba.com/v1/bill/electricity', 'POST', 'tx-1', self::ELECTRICITY], [$first['url'], $first['method'], $first['key'], $first['body']]);
        $this->assertSame(['https://api.nomba.com/v1/bill/cabletv', 'tx-2'], [$this->api(1)['url'], $this->api(1)['key']]);
        $this->assertSame(['https://api.nomba.com/v1/bill/betting', 'override'], [$this->api(2)['url'], $this->api(2)['key']]);
    }

    public function testAFailedPaymentWithNoResponseIsNotRetriedAndReportsItsKey(): void
    {
        $this->queue[] = self::network();
        $e = self::thrown(fn () => $this->nomba->bills->payElectricity(self::ELECTRICITY));
        $this->assertInstanceOf(OutcomeUnknownException::class, $e);
        $this->assertSame('tx-1', $e->idempotencyKey);
        $this->assertCount(2, $this->calls);
    }

    public function testANon00BodyCodeIsANombaException(): void
    {
        $this->queue[] = self::ok(null, '400');
        $this->assertInstanceOf(NombaException::class, self::thrown(fn () => $this->nomba->bills->payElectricity(self::ELECTRICITY)));
    }
}
