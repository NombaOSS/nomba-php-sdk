<?php

declare(strict_types=1);

namespace Nomba\Tests\VirtualAccounts\V1;

use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Tests\TestCase;

final class VirtualAccountsTest extends TestCase
{
    private const PARAMS = ['accountRef' => '1oWbJQQHLyQqqf1SwxjSpudeA21', 'accountName' => 'Daniel Scorsese'];

    public function testCreatePostsTheParams(): void
    {
        $created = ['accountRef' => self::PARAMS['accountRef'], 'bankAccountNumber' => '9391076543'];
        $this->queue[] = self::ok($created);
        $body = self::PARAMS + ['currency' => 'NGN', 'expectedAmount' => 5000, 'expiryDate' => '2026-01-30 12:15:00'];
        $this->assertSame($created, $this->nomba->virtualAccounts->create($body));
        $call = $this->api();
        $this->assertSame(['https://api.nomba.com/v1/accounts/virtual', 'POST', $body], [$call['url'], $call['method'], $call['body']]);
        $this->assertSame(['accountId', 'Content-Type', 'Authorization', 'X-Idempotent-key'], array_keys(self::withoutSdkVersionHeader($call['headers'])));
    }

    public function testCreateForSubAccount(): void
    {
        $this->nomba->virtualAccounts->createForSubAccount('sub-1', self::PARAMS);
        $this->assertSame(['https://api.nomba.com/v1/accounts/virtual/sub-1', 'POST', self::PARAMS], [$this->api()['url'], $this->api()['method'], $this->api()['body']]);
    }

    public function testGetUpdateAndExpireUseTheIdentifierPath(): void
    {
        $this->nomba->virtualAccounts->get('REF 1');
        $this->nomba->virtualAccounts->update('0107841806', ['newAccountRef' => 'INVOICE_20230908_0001', 'expectedAmount' => '100.0']);
        $this->nomba->virtualAccounts->expire('0107841806');
        $this->assertSame([
            ['https://api.nomba.com/v1/accounts/virtual/REF%201', 'GET', null],
            ['https://api.nomba.com/v1/accounts/virtual/0107841806', 'PUT', ['newAccountRef' => 'INVOICE_20230908_0001', 'expectedAmount' => '100.0']],
            ['https://api.nomba.com/v1/accounts/virtual/0107841806', 'DELETE', null],
        ], array_map(fn ($c) => [$c['url'], $c['method'], $c['body']], $this->apiCalls()));
    }

    public function testBadIdentifiersAreRejected(): void
    {
        $this->assertRejectsBadIds(
            fn ($id) => $this->nomba->virtualAccounts->get($id),
            fn ($id) => $this->nomba->virtualAccounts->expire($id),
        );
    }

    public function testListPostsTheFilterAndAlwaysSendsAnObjectBody(): void
    {
        $page = ['results' => [], 'cursor' => ''];
        array_push($this->queue, self::ok($page), self::ok($page));
        $this->assertSame($page, $this->nomba->virtualAccounts->list(['expired' => false, 'accountName' => 'Daniel Scorsese'], ['limit' => 10, 'cursor' => 'abc']));
        $this->assertSame(['https://api.nomba.com/v1/accounts/virtual/list?limit=10&cursor=abc', 'POST', ['expired' => false, 'accountName' => 'Daniel Scorsese']], [$this->api(0)['url'], $this->api(0)['method'], $this->api(0)['body']]);
        $this->nomba->virtualAccounts->list();
        $this->assertSame(['https://api.nomba.com/v1/accounts/virtual/list', '{}'], [$this->api(1)['url'], $this->api(1)['raw']]);
    }

    public function testIterateWalksEveryPageWithTheSameFilter(): void
    {
        array_push($this->queue, self::ok(['results' => [['accountRef' => 'a'], ['accountRef' => 'b']], 'cursor' => 'c1']), self::ok(['results' => [['accountRef' => 'c']], 'cursor' => '']));
        $refs = array_column(iterator_to_array($this->nomba->virtualAccounts->iterate(['expired' => true], ['limit' => 2]), false), 'accountRef');
        $this->assertSame(['a', 'b', 'c'], $refs);
        $this->assertSame('https://api.nomba.com/v1/accounts/virtual/list?limit=2', $this->api(0)['url']);
        $this->assertSame(['https://api.nomba.com/v1/accounts/virtual/list?limit=2&cursor=c1', ['expired' => true]], [$this->api(1)['url'], $this->api(1)['body']]);
    }

    public function testAnApiErrorSurfacesAsNombaException(): void
    {
        $this->queue[] = self::failed(400, '02', 'accountRef can not be null');
        $e = self::thrown(fn () => $this->nomba->virtualAccounts->create(self::PARAMS));
        $this->assertSame([NombaException::class, 400, '02'], [$e::class, $e->status, $e->nombaCode]);
    }

    public function testIterateStartsFromAGivenCursor(): void
    {
        array_push($this->queue, self::ok(['results' => [['accountRef' => 'a']], 'cursor' => 'c2']), self::ok(['results' => [['accountRef' => 'b']], 'cursor' => '']));
        $refs = array_column(iterator_to_array($this->nomba->virtualAccounts->iterate([], ['cursor' => 'start']), false), 'accountRef');
        $this->assertSame(['a', 'b'], $refs);
        $this->assertSame('https://api.nomba.com/v1/accounts/virtual/list?cursor=start', $this->api(0)['url']);
        $this->assertSame('https://api.nomba.com/v1/accounts/virtual/list?cursor=c2', $this->api(1)['url']);
    }
}
