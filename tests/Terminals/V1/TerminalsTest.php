<?php

declare(strict_types=1);

namespace Nomba\Tests\Terminals\V1;

use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Tests\TestCase;

final class TerminalsTest extends TestCase
{
    private const PARAMS = ['serialNumber' => '91235335668790', 'terminalLabel' => 'Front desk'];
    private const PUSH = ['merchantTxRef' => 'tx-1', 'amount' => 50000, 'currency' => 'NGN'];

    private function triples(): array
    {
        return array_map(fn ($c) => [$c['url'], $c['method'], $c['body']], $this->apiCalls());
    }

    public function testAssignAndUnassignFromParent(): void
    {
        $this->nomba->terminals->assignToParent(self::PARAMS);
        $this->nomba->terminals->unassignFromParent(self::PARAMS);
        $this->assertSame([
            ['https://api.nomba.com/v1/terminals/assign', 'POST', self::PARAMS],
            ['https://api.nomba.com/v1/terminals/unassign', 'POST', self::PARAMS],
        ], $this->triples());
    }

    public function testAssignAndUnassignFromSubAccount(): void
    {
        $this->nomba->terminals->assignToSubAccount('sub-1', self::PARAMS);
        $this->nomba->terminals->unassignFromSubAccount('sub-1', self::PARAMS);
        $this->assertSame([
            ['https://api.nomba.com/v1/terminals/assign/sub-1', 'POST', self::PARAMS],
            ['https://api.nomba.com/v1/terminals/unassign/sub-1', 'POST', self::PARAMS],
        ], $this->triples());
    }

    public function testPushPaymentRequestSendsAccountIdAnyway(): void
    {
        $this->nomba->terminals->pushPaymentRequest('201124LM', self::PUSH);
        $call = $this->api();
        $this->assertSame('https://api.nomba.com/v1/terminals/payment-request/201124LM', $call['url']);
        $this->assertSame('acc-1', $call['headers']['accountId']);
        $this->assertSame(self::PUSH, $call['body']);
    }

    public function testBadPathIdsAreRejected(): void
    {
        $this->assertRejectsBadIds(
            fn ($id) => $this->nomba->terminals->assignToSubAccount($id, self::PARAMS),
            fn ($id) => $this->nomba->terminals->unassignFromSubAccount($id, self::PARAMS),
            fn ($id) => $this->nomba->terminals->pushPaymentRequest($id, ['merchantTxRef' => 'x', 'amount' => 1, 'currency' => 'NGN']),
        );
    }

    public function testPushPaymentRequestDefaultsTheKeyToMerchantTxRefAndItCanBeOverridden(): void
    {
        $this->nomba->terminals->pushPaymentRequest('201124LM', self::PUSH);
        $this->nomba->terminals->pushPaymentRequest('201124LM', self::PUSH, 'override');
        $this->assertSame(['tx-1', 'override'], array_column($this->apiCalls(), 'key'));
    }

    public function testAMissingMerchantTxRefIsGenerated(): void
    {
        $this->nomba->terminals->pushPaymentRequest('201124LM', ['amount' => 50000, 'currency' => 'NGN']);
        $call = $this->api();
        $this->assertMatchesRegularExpression(self::UUID, $call['key']);
        $this->assertSame($call['key'], $call['body']['merchantTxRef']);
    }
}
