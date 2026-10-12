<?php

declare(strict_types=1);

namespace Nomba\Tests\Resources\V1;

use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Tests\TestCase;

final class RequeryTest extends TestCase
{
    public function testFetchParentTransactionSendsTheLookupAsQuery(): void
    {
        $this->nomba->requery->fetchParentTransaction(['transactionRef' => 'tx-1']);
        $this->assertSame(['GET', 'https://api.nomba.com/v1/transactions/accounts/single?transactionRef=tx-1'], [$this->api()['method'], $this->api()['url']]);
    }

    public function testFetchParentTransactionByOtherReferences(): void
    {
        $this->nomba->requery->fetchParentTransaction(['merchantTxRef' => 'm-1', 'orderReference' => 'o-1', 'orderId' => 'id-1']);
        $this->assertSame('https://api.nomba.com/v1/transactions/accounts/single?merchantTxRef=m-1&orderReference=o-1&orderId=id-1', $this->api()['url']);
    }

    public function testFetchSubAccountTransaction(): void
    {
        $this->nomba->requery->fetchSubAccountTransaction('sub-1', ['transactionRef' => 'tx-1']);
        $this->assertSame('https://api.nomba.com/v1/transactions/accounts/sub-1/single?transactionRef=tx-1', $this->api()['url']);
    }

    public function testRequeryBySessionEncodesTheSessionId(): void
    {
        $this->nomba->requery->requeryBySession('session/1');
        $this->assertSame(['GET', 'https://api.nomba.com/v1/transactions/requery/session%2F1'], [$this->api()['method'], $this->api()['url']]);
    }

    public function testBadPathIdsAreRejected(): void
    {
        $this->assertRejectsBadIds(
            fn ($id) => $this->nomba->requery->fetchSubAccountTransaction($id, ['transactionRef' => 'tx-1']),
            fn ($id) => $this->nomba->requery->requeryBySession($id),
        );
    }
}
