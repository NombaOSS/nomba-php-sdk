<?php

declare(strict_types=1);

namespace Nomba\Tests\GlobalCollections\V1;

use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Tests\TestCase;

final class GlobalCollectionsTest extends TestCase
{
    private const INFLOW = ['phoneNumber' => '0980802000', 'callbackUrl' => 'https://example.com/hook', 'amount' => 10, 'currency' => 'CDF', 'topupVendor' => 'AIRTEL'];

    public function testReadEndpointsHitTheirPaths(): void
    {
        $this->nomba->globalCollections->inflowProviders();
        $this->nomba->globalCollections->getTransaction('a822e327');
        $this->assertSame('https://api.nomba.com/v1/global-collection/drc/inflow/providers', $this->api(0)['url']);
        $this->assertSame(['GET', 'https://api.nomba.com/v1/global-collection/transactions/a822e327'], [$this->api(1)['method'], $this->api(1)['url']]);
    }

    public function testInitiateInflowGeneratesOneKeyForBodyAndHeader(): void
    {
        $this->nomba->globalCollections->initiateInflow(self::INFLOW);
        $call = $this->api();
        $this->assertSame('https://api.nomba.com/v1/global-collection/inflow/initiate', $call['url']);
        $this->assertSame(self::INFLOW + ['idempotencyKey' => $call['key']], $call['body']);
        $this->assertMatchesRegularExpression(self::UUID, $call['key']);
    }

    public function testInitiateInflowUsesTheCallersKeyAndAnUnknownOutcomeReportsIt(): void
    {
        $this->queue[] = self::network();
        $e = self::thrown(fn () => $this->nomba->globalCollections->initiateInflow(self::INFLOW + ['idempotencyKey' => 'mine']));
        $this->assertInstanceOf(OutcomeUnknownException::class, $e);
        $this->assertSame('mine', $e->idempotencyKey);
        $this->assertSame('mine', $this->api()['body']['idempotencyKey']);
    }

    public function testGetTransactionRejectsBadIds(): void
    {
        $this->assertRejectsBadIds(fn ($id) => $this->nomba->globalCollections->getTransaction($id));
    }

    public function testAnEmptyKeyIsReplacedAndBodyAndHeaderStillMatch(): void
    {
        $this->nomba->globalCollections->initiateInflow(self::INFLOW + ['idempotencyKey' => '']);
        $call = $this->api();
        $this->assertMatchesRegularExpression(self::UUID, $call['key']);
        $this->assertSame($call['key'], $call['body']['idempotencyKey']);
    }
}
