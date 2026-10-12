<?php

declare(strict_types=1);

namespace Nomba\Tests;

use Nomba\MemoryTokenStore;
use Nomba\Nomba;

/**
 * Runs the client against a scripted transport. Queue responses in $queue: an [status, body] pair, a
 * Throwable (network failure), or a Closure returning either. An empty queue answers ok([]).
 * Unless TOKEN_FIRST is false, the first response is a token issue, as in the Node tests.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected const TOKEN_FIRST = true;
    protected const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    /** @var list<array{method: string, url: string, headers: array, key: ?string, raw: ?string, body: mixed, timeoutMs: int}> */
    protected array $calls = [];
    protected array $queue = [];
    protected Nomba $nomba;

    protected function setUp(): void
    {
        if (static::TOKEN_FIRST) {
            $this->queue[] = self::ok(self::token(1));
        }
        $this->nomba = $this->client();
    }

    protected function client(array $opts = []): Nomba
    {
        return new Nomba(...$opts + [
            'clientId' => 'cid',
            'clientSecret' => 'secret',
            'accountId' => 'acc-1',
            'retryDelayMs' => 0,
            // Never the default FileTokenStore: tests must not share a token through the temp dir.
            'tokenStore' => new MemoryTokenStore(),
            'transport' => $this->transport(...),
        ]);
    }

    public function transport(string $method, string $url, array $headers, ?string $body, int $timeoutMs): array
    {
        $this->calls[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'key' => $headers['X-Idempotent-key'] ?? null,
            'raw' => $body,
            'body' => $body === null ? null : json_decode($body, true),
            'timeoutMs' => $timeoutMs,
        ];
        $next = $this->queue ? array_shift($this->queue) : self::ok([]);
        if ($next instanceof \Closure) {
            $next = $next();
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }
        return $next;
    }

    /** The n-th API call after the token issue. */
    protected function api(int $n = 0): array
    {
        return $this->calls[$n + 1] ?? throw new \LogicException("No API call $n");
    }

    protected function apiCalls(): array
    {
        return array_slice($this->calls, 1);
    }

    protected static function ok(mixed $data = null, string $code = '00', int $status = 200): array
    {
        return [$status, json_encode(['code' => $code, 'description' => 'Success', 'data' => $data])];
    }

    protected static function failed(int $status, ?string $code = null, string $description = 'failed'): array
    {
        return [$status, json_encode(['code' => $code ?? (string) $status, 'description' => $description])];
    }

    protected static function token(int $n, int $minutes = 30): array
    {
        return [
            'businessId' => 'biz',
            'access_token' => "at$n",
            'refresh_token' => "rt$n",
            'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', time() + $minutes * 60),
        ];
    }

    /** Every request's headers minus the version header, so tests don't hardcode it against release bumps. */
    protected static function withoutSdkVersionHeader(array $headers): array
    {
        unset($headers['X-Nomba-Php-Sdk-Version']);
        return $headers;
    }

    protected static function network(): \RuntimeException
    {
        return new \RuntimeException('Network error: connection reset');
    }

    /** The exception $fn throws; fails the test if it returns. */
    protected static function thrown(callable $fn): \Throwable
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            return $e;
        }
        self::fail('Expected an exception');
    }

    /** Asserts every $fn rejects $bad path ids ("", ".", "..") before anything is sent. */
    protected function assertRejectsBadIds(callable ...$fns): void
    {
        foreach (['', '.', '..'] as $bad) {
            foreach ($fns as $fn) {
                $e = self::thrown(fn () => $fn($bad));
                $this->assertInstanceOf(\InvalidArgumentException::class, $e);
                $this->assertStringContainsString('Invalid id', $e->getMessage());
            }
        }
        $this->assertSame([], $this->calls);
    }
}
