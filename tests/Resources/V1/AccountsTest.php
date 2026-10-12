<?php

declare(strict_types=1);

namespace Nomba\Tests\Resources\V1;

use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Tests\TestCase;

final class AccountsTest extends TestCase
{
    public function testGetParentAccount(): void
    {
        $this->queue[] = self::ok(['accountId' => 'a']);
        $this->assertSame(['accountId' => 'a'], $this->nomba->accounts->getParentAccount());
        $this->assertSame(['GET', 'https://api.nomba.com/v1/accounts/parent'], [$this->api()['method'], $this->api()['url']]);
        $this->assertSame(['accountId' => 'acc-1', 'Authorization' => 'Bearer at1'], self::withoutSdkVersionHeader($this->api()['headers']));
    }

    public function testGetParentBalance(): void
    {
        $balance = ['amount' => '281946.0', 'currency' => 'NGN', 'timeCreated' => '2026-03-08T14:56:59.000Z'];
        $this->queue[] = self::ok($balance);
        $this->assertSame($balance, $this->nomba->accounts->getParentBalance());
        $this->assertSame('https://api.nomba.com/v1/accounts/balance', $this->api()['url']);
    }

    public function testGetSubAccountSendsOnlyTheLookupFieldsGiven(): void
    {
        $this->nomba->accounts->getSubAccount(['accountRef' => 'my_ref']);
        $this->assertSame('https://api.nomba.com/v1/accounts/sub-account-details?accountRef=my_ref', $this->api()['url']);
    }

    public function testGetSubAccountWithNoLookupHasNoQueryString(): void
    {
        $this->nomba->accounts->getSubAccount();
        $this->assertSame('https://api.nomba.com/v1/accounts/sub-account-details', $this->api()['url']);
    }

    public function testGetSubAccountBalanceEncodesTheId(): void
    {
        $this->nomba->accounts->getSubAccountBalance('sub/1');
        $this->assertSame('https://api.nomba.com/v1/accounts/sub%2F1/balance', $this->api()['url']);
    }

    public function testListParentTerminalsPassesFiltersAndPagination(): void
    {
        $page = ['results' => [], 'cursor' => ''];
        $this->queue[] = self::ok($page);
        $this->assertSame($page, $this->nomba->accounts->listParentTerminals(['limit' => 2, 'cursor' => 'abc', 'terminalLabel' => 'M.A Terminal']));
        $this->assertSame('https://api.nomba.com/v1/accounts/terminals?limit=2&cursor=abc&terminalLabel=M.A+Terminal', $this->api()['url']);
    }

    public function testListSubAccountTerminalsUsesTheSubAccountPath(): void
    {
        $this->nomba->accounts->listSubAccountTerminals('sub-1', ['serialNumber' => '555']);
        $this->assertSame('https://api.nomba.com/v1/accounts/sub-1/terminals?serialNumber=555', $this->api()['url']);
    }

    public function testAnEmptyCursorIsNotSent(): void
    {
        $this->nomba->accounts->listParentTerminals(['limit' => 5, 'cursor' => '']);
        $this->assertSame('https://api.nomba.com/v1/accounts/terminals?limit=5', $this->api()['url']);
    }

    public function testTheQueryStringSurvivesA401RenewalRetry(): void
    {
        array_push($this->queue, self::failed(401, '401', 'Unauthorized'), self::ok(['access_token' => 'at2'] + self::token(1)), self::ok(['results' => [], 'cursor' => '']));
        $this->nomba->accounts->listParentTerminals(['limit' => 5, 'cursor' => 'abc']);
        $this->assertSame('https://api.nomba.com/v1/accounts/terminals?limit=5&cursor=abc', $this->calls[3]['url']);
        $this->assertSame('Bearer at2', $this->calls[3]['headers']['Authorization']);
    }

    public function testIterateParentTerminalsWalksEveryPage(): void
    {
        array_push($this->queue, self::ok(['results' => [['terminalId' => 't1'], ['terminalId' => 't2']], 'cursor' => 'c1']), self::ok(['results' => [['terminalId' => 't3']], 'cursor' => '']));
        $ids = array_column(iterator_to_array($this->nomba->accounts->iterateParentTerminals(['limit' => 2]), false), 'terminalId');
        $this->assertSame(['t1', 't2', 't3'], $ids);
        $this->assertSame('https://api.nomba.com/v1/accounts/terminals?limit=2', $this->api(0)['url']);
        $this->assertSame('https://api.nomba.com/v1/accounts/terminals?limit=2&cursor=c1', $this->api(1)['url']);
    }

    public function testIterationIsLazyAndStartsFromAGivenCursor(): void
    {
        $this->queue[] = self::ok(['results' => [['terminalId' => 't1'], ['terminalId' => 't2']], 'cursor' => 'c1']);
        foreach ($this->nomba->accounts->iterateParentTerminals(['cursor' => 'start']) as $t) {
            $this->assertSame('t1', $t['terminalId']);
            break;
        }
        $this->assertCount(2, $this->calls); // token + first page only
        $this->assertSame('https://api.nomba.com/v1/accounts/terminals?cursor=start', $this->api()['url']);
    }

    public function testIterateSubAccountTerminalsKeepsThePathOnEveryPage(): void
    {
        array_push($this->queue, self::ok(['results' => [['terminalId' => 't1']], 'cursor' => 'c1']), self::ok(['results' => [['terminalId' => 't2']], 'cursor' => '']));
        $ids = array_column(iterator_to_array($this->nomba->accounts->iterateSubAccountTerminals('sub-1'), false), 'terminalId');
        $this->assertSame(['t1', 't2'], $ids);
        $this->assertSame('https://api.nomba.com/v1/accounts/sub-1/terminals?cursor=c1', $this->api(1)['url']);
    }

    public function testIterationThrowsAndStopsWhenALaterPageFails(): void
    {
        $this->nomba = $this->client(['maxAttempts' => 1]);
        array_push($this->queue, self::ok(['results' => [['terminalId' => 't1']], 'cursor' => 'c1']), self::failed(500, '500', 'Server error'));
        $ids = [];
        $e = self::thrown(function () use (&$ids) {
            foreach ($this->nomba->accounts->iterateParentTerminals() as $t) {
                $ids[] = $t['terminalId'];
            }
        });
        $this->assertSame(500, $e->status);
        $this->assertSame(['t1'], $ids);
    }

    public function testBadPathIdsAreRejected(): void
    {
        $this->assertRejectsBadIds(fn ($id) => $this->nomba->accounts->getSubAccountBalance($id));
    }
}
