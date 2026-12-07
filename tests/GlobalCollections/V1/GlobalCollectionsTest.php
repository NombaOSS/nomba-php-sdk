<?php

declare(strict_types=1);

namespace Nomba\Tests\GlobalCollections\V1;

use Nomba\IdempotencyKeyAbsentException;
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

    public function testInitiateInflowSendsOneKeyForBodyAndHeader(): void
    {
        $this->nomba->globalCollections->initiateInflow(self::INFLOW + ['idempotencyKey' => 'mine']);
        $call = $this->api();
        $this->assertSame('https://api.nomba.com/v1/global-collection/inflow/initiate', $call['url']);
        $this->assertSame(self::INFLOW + ['idempotencyKey' => 'mine'], $call['body']);
        $this->assertSame('mine', $call['key']);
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

    public function testAMissingOrEmptyKeyThrowsBeforeAnythingIsSent(): void
    {
        foreach ([self::INFLOW, self::INFLOW + ['idempotencyKey' => '']] as $params) {
            $e = self::thrown(fn () => $this->nomba->globalCollections->initiateInflow($params));
            $this->assertInstanceOf(IdempotencyKeyAbsentException::class, $e);
            $this->assertSame(['idempotencyKey', '/v1/global-collection/inflow/initiate'], [$e->field, $e->path]);
        }
        $this->assertSame([], $this->apiCalls());
    }

    public function testAKeyOfLiteralZeroIsAValidKeyNotAnAbsentOne(): void
    {
        $this->nomba->globalCollections->initiateInflow(self::INFLOW + ['idempotencyKey' => '0']);
        $this->assertSame('0', $this->api()['body']['idempotencyKey']);
    }
}
