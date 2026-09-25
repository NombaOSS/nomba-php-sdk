<?php

declare(strict_types=1);

namespace Nomba\Resources;

use Nomba\Nomba;
use Nomba\Util;

/**
 * Webhook management. Documented in the guide only (no API reference page). Its examples answer code "200",
 * not "00", and never mark request fields as required, so every field is optional here.
 *
 * List responses are { list, pageToken }. The guide does not say how to send pageToken back, so the SDK does
 * not paginate.
 */
final class Webhooks
{
    private const OK_CODES = ['00', '200'];

    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * POST /v1/webhooks/event-logs. Webhooks sent to your system and how your server answered.
     *
     * @param array{coreUserId?: string, limit?: int, eventType?: string, startDateTime?: string, endDateTime?: string} $params
     */
    public function eventLogs(array $params = []): ?array
    {
        return $this->client->request('POST', '/v1/webhooks/event-logs', body: $params, okCodes: self::OK_CODES);
    }

    /**
     * POST /v1/webhooks/events. Your webhook subscriptions.
     *
     * @param array{coreUserId?: string, limit?: int} $params
     */
    public function events(array $params = []): ?array
    {
        return $this->client->request('POST', '/v1/webhooks/events', body: $params, okCodes: self::OK_CODES);
    }

    /**
     * POST /v1/webhooks/re-push. Resends one event. Takes an event log's hookRequestId; the request field is
     * spelled hooksRequestId, as the guide shows.
     */
    public function repush(string $hookRequestId, ?string $idempotencyKey = null): void
    {
        $this->post('re-push', ['hooksRequestId' => $hookRequestId], $idempotencyKey);
    }

    /** POST /v1/webhooks/bulk-re-push */
    public function bulkRepush(array $hookRequestIds, ?string $idempotencyKey = null): void
    {
        $this->post('bulk-re-push', ['hooksRequestIds' => array_values($hookRequestIds)], $idempotencyKey);
    }

    /**
     * POST /v1/webhooks/replay. Resends every matching event in the time window. INCONCLUSIVE and PUSHED
     * events may already have reached your server: make your handler idempotent.
     *
     * @param array{startDate: string, endDate: string, filter?: array{statuses?: list<string>, eventTypes?: list<string>}} $params RFC 3339 dates
     */
    public function replay(array $params, ?string $idempotencyKey = null): void
    {
        $this->post('replay', $params, $idempotencyKey);
    }

    // These answer with no data.
    private function post(string $path, array $body, ?string $idempotencyKey): void
    {
        $this->client->request('POST', "/v1/webhooks/$path", body: $body, okCodes: self::OK_CODES, idempotencyKey: $idempotencyKey);
    }
}
