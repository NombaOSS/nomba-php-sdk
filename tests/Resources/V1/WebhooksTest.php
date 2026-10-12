<?php

declare(strict_types=1);

namespace Nomba\Tests\Resources\V1;

use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Tests\TestCase;

final class WebhooksTest extends TestCase
{
    private const BASE = 'https://api.nomba.com/v1/webhooks';

    public function testEventLogsAndEventsPostTheirFiltersAndAcceptCode200(): void
    {
        $page = ['list' => [['hookRequestId' => 'h1']], 'pageToken' => 't'];
        array_push($this->queue, self::ok($page, '200'), self::ok(['list' => [], 'pageToken' => ''], '200'));
        $filters = ['coreUserId' => 'u1', 'limit' => 1, 'eventType' => 'payment_success'];
        $this->assertSame($page, $this->nomba->webhooks->eventLogs($filters));
        $this->nomba->webhooks->events(['limit' => 20]);
        $this->assertSame(['POST', self::BASE . '/event-logs', $filters], [$this->api(0)['method'], $this->api(0)['url'], $this->api(0)['body']]);
        $this->assertSame([self::BASE . '/events', ['limit' => 20]], [$this->api(1)['url'], $this->api(1)['body']]);
    }

    public function testRepushAndBulkRepushUseTheGuidesFieldNames(): void
    {
        array_push($this->queue, [200, '{"code":"200","description":"ok"}']);
        $this->nomba->webhooks->repush('h1');
        $this->nomba->webhooks->bulkRepush(['h1', 'h2']);
        $this->assertSame([self::BASE . '/re-push', ['hooksRequestId' => 'h1']], [$this->api(0)['url'], $this->api(0)['body']]);
        $this->assertSame([self::BASE . '/bulk-re-push', ['hooksRequestIds' => ['h1', 'h2']]], [$this->api(1)['url'], $this->api(1)['body']]);
    }

    public function testReplayPostsTheWindowAndFilter(): void
    {
        $params = ['startDate' => '2026-01-27T00:00:00Z', 'endDate' => '2026-01-28T23:59:59Z', 'filter' => ['statuses' => ['FAILED'], 'eventTypes' => ['PAYMENT_SUCCESS']]];
        $this->nomba->webhooks->replay($params, 'k');
        $call = $this->api();
        $this->assertSame([self::BASE . '/replay', 'POST', 'k', $params], [$call['url'], $call['method'], $call['key'], $call['body']]);
    }

    public function testEventLogsWithNoFiltersSendsAnObject(): void
    {
        $this->nomba->webhooks->eventLogs();
        $this->assertSame('{}', $this->api()['raw']);
    }

    public function testAnErrorCodeIsANombaException(): void
    {
        $this->queue[] = self::ok(null, '400');
        $this->assertInstanceOf(NombaException::class, self::thrown(fn () => $this->nomba->webhooks->eventLogs()));
    }

    public function testAReplayWithNoResponseIsNotRetried(): void
    {
        $this->queue[] = self::network();
        $this->assertInstanceOf(OutcomeUnknownException::class, self::thrown(fn () => $this->nomba->webhooks->replay(['startDate' => 'a', 'endDate' => 'b'])));
        $this->assertCount(2, $this->calls);
    }
}
