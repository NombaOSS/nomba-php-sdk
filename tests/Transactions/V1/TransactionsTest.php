<?php

declare(strict_types=1);

namespace Nomba\Tests\Transactions\V1;

use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Tests\TestCase;

final class TransactionsTest extends TestCase
{
    public function testListBankTransactionsSendsPagingAndDates(): void
    {
        $this->nomba->transactions->listBankTransactions(['limit' => 10, 'dateFrom' => '2023-01-01T00:00:00', 'dateTo' => '2024-09-30T23:59:59']);
        $this->assertSame(['GET', 'https://api.nomba.com/v1/transactions/bank?limit=10&dateFrom=2023-01-01T00%3A00%3A00&dateTo=2024-09-30T23%3A59%3A59'], [$this->api()['method'], $this->api()['url']]);
    }

    public function testListParentAndSubAccountTransactions(): void
    {
        $this->nomba->transactions->listParentTransactions(['limit' => 5]);
        $this->nomba->transactions->listSubAccountTransactions('sub-1', ['limit' => 5]);
        $this->assertSame([
            'https://api.nomba.com/v1/transactions/accounts?limit=5',
            'https://api.nomba.com/v1/transactions/accounts/sub-1?limit=5',
        ], array_column($this->apiCalls(), 'url'));
    }

    public function testFilterParentTransactionsPostsTheFilterWithPagingAsQuery(): void
    {
        $this->nomba->transactions->filterParentTransactions(['status' => 'SUCCESS', 'merchantTxRef' => 'm-1'], ['limit' => 10, 'cursor' => 'abc']);
        $call = $this->api();
        $this->assertSame(['https://api.nomba.com/v1/transactions/accounts?limit=10&cursor=abc', 'POST', ['status' => 'SUCCESS', 'merchantTxRef' => 'm-1']], [$call['url'], $call['method'], $call['body']]);
    }

    public function testFilterSubAccountTransactions(): void
    {
        $this->nomba->transactions->filterSubAccountTransactions('sub-1', ['type' => 'transfer']);
        $call = $this->api();
        $this->assertSame(['https://api.nomba.com/v1/transactions/accounts/sub-1', 'POST', ['type' => 'transfer']], [$call['url'], $call['method'], $call['body']]);
    }

    public function testBadPathIdsAreRejected(): void
    {
        $this->assertRejectsBadIds(
            fn ($id) => $this->nomba->transactions->listSubAccountTransactions($id),
            fn ($id) => $this->nomba->transactions->filterSubAccountTransactions($id),
        );
    }

    public function testIterateBankTransactionsWalksEveryPage(): void
    {
        array_push($this->queue, self::ok(['results' => [['status' => 'SUCCESS']], 'cursor' => 'c1']), self::ok(['results' => [['status' => 'REFUND']], 'cursor' => '']));
        $statuses = array_column(iterator_to_array($this->nomba->transactions->iterateBankTransactions(['limit' => 1]), false), 'status');
        $this->assertSame(['SUCCESS', 'REFUND'], $statuses);
        $this->assertSame('https://api.nomba.com/v1/transactions/bank?limit=1', $this->api(0)['url']);
        $this->assertSame('https://api.nomba.com/v1/transactions/bank?limit=1&cursor=c1', $this->api(1)['url']);
    }

    public function testIterateSubAccountTransactionsKeepsTheId(): void
    {
        array_push($this->queue, self::ok(['results' => [['id' => 't1']], 'cursor' => 'c1']), self::ok(['results' => [['id' => 't2']], 'cursor' => '']));
        $ids = array_column(iterator_to_array($this->nomba->transactions->iterateSubAccountTransactions('sub-1'), false), 'id');
        $this->assertSame(['t1', 't2'], $ids);
        $this->assertSame('https://api.nomba.com/v1/transactions/accounts/sub-1?cursor=c1', $this->api(1)['url']);
    }

    public function testFilteredIterationCarriesTheFilterAcrossPages(): void
    {
        array_push($this->queue, self::ok(['results' => [['id' => 't1']], 'cursor' => 'c1']), self::ok(['results' => [['id' => 't2']], 'cursor' => '']), self::ok(['results' => [['id' => 's1']], 'cursor' => '']));
        $ids = array_column(iterator_to_array($this->nomba->transactions->iterateFilteredParentTransactions(['status' => 'SUCCESS'], ['limit' => 1]), false), 'id');
        $this->assertSame(['t1', 't2'], $ids);
        $this->assertSame(['https://api.nomba.com/v1/transactions/accounts?limit=1&cursor=c1', ['status' => 'SUCCESS']], [$this->api(1)['url'], $this->api(1)['body']]);
        $sub = array_column(iterator_to_array($this->nomba->transactions->iterateFilteredSubAccountTransactions('sub-1', ['type' => 'transfer']), false), 'id');
        $this->assertSame(['s1'], $sub);
    }

    public function testAResultWithNoResultsDoesNotBreakIteration(): void
    {
        $this->queue[] = self::ok(['cursor' => '']);
        $this->assertSame([], iterator_to_array($this->nomba->transactions->iterateParentTransactions(), false));
    }

    public function testListVirtualAccountTransactionsSendsVirtualAccountAndDates(): void
    {
        $this->nomba->transactions->listVirtualAccountTransactions(['accountNumber' => '8578228675', 'dateFrom' => '2025-06-24', 'dateTo' => '2025-06-25']);
        $this->assertSame(['GET', 'https://api.nomba.com/v1/transactions/virtual?virtual_account=8578228675&dateFrom=2025-06-24&dateTo=2025-06-25'], [$this->api()['method'], $this->api()['url']]);
    }
}
