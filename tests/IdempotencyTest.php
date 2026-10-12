<?php

declare(strict_types=1);

namespace Nomba\Tests;

use Nomba\NombaException;
use Nomba\OutcomeUnknownException;

// A live sandbox check (2026-09-22) found X-Idempotent-key does not dedupe: two calls with the identical key
// and body both went through as separate transfers/orders. So a mutating call is not retried on any failure
// whose outcome is ambiguous. Only GETs and 429s (never processed at all) are retried.
final class IdempotencyTest extends TestCase
{
    private const TRANSFER = ['amount' => 1, 'accountNumber' => '0123456789', 'accountName' => 'A B', 'bankCode' => '058', 'merchantTxRef' => 'tx-1'];

    private function post(?string $key = null): mixed
    {
        return $this->nomba->request('POST', '/v1/x', body: ['a' => 1], idempotencyKey: $key);
    }

    private function keys(): array
    {
        return array_column($this->apiCalls(), 'key');
    }

    public function testMutatingCallsCarryAGeneratedUuidAndGetsNone(): void
    {
        $this->post();
        $this->nomba->request('GET', '/v1/x');
        [$postKey, $getKey] = $this->keys();
        $this->assertMatchesRegularExpression(self::UUID, $postKey);
        $this->assertNull($getKey);
    }

    public function testACallerSuppliedKeyIsSentAsIs(): void
    {
        $this->post('my-key');
        $this->assertSame(['my-key'], $this->keys());
    }

    public function testEachCallGetsItsOwnGeneratedKey(): void
    {
        $this->post();
        $this->post();
        $this->assertCount(2, array_unique($this->keys()));
    }

    public function testAMutatingCallIsNotRetriedOnA5xx(): void
    {
        $this->queue[] = self::failed(500);
        $this->assertInstanceOf(OutcomeUnknownException::class, self::thrown(fn () => $this->post()));
        $this->assertCount(1, $this->apiCalls());
    }

    public function testAMutatingCallIsNotRetriedOnANetworkErrorOrTimeout(): void
    {
        $this->queue[] = self::network();
        $this->assertInstanceOf(OutcomeUnknownException::class, self::thrown(fn () => $this->post()));
        $this->assertCount(1, $this->apiCalls());
        $this->queue[] = new \RuntimeException('Network error: Operation timed out');
        $this->assertInstanceOf(OutcomeUnknownException::class, self::thrown(fn () => $this->post()));
        $this->assertCount(2, $this->apiCalls());
    }

    public function testAGetIsRetriedOnA5xxUntilItSucceeds(): void
    {
        array_push($this->queue, self::failed(500), self::failed(503), self::ok(['done' => true]));
        $this->assertSame(['done' => true], $this->nomba->request('GET', '/v1/x'));
        $this->assertCount(3, $this->apiCalls());
    }

    public function testOutcomeUnknownCarriesTheCallDetails(): void
    {
        $this->queue[] = self::failed(502);
        $e = self::thrown(fn () => $this->post('k-1'));
        $this->assertInstanceOf(OutcomeUnknownException::class, $e);
        $this->assertSame(['POST', '/v1/x', 'k-1', 1], [$e->method, $e->path, $e->idempotencyKey, $e->attempts]);
        $this->assertInstanceOf(NombaException::class, $e->getPrevious());
        $this->assertCount(1, $this->apiCalls());
    }

    public function testA409SameKeyInFlightIsUnknownAfterOneAttempt(): void
    {
        $this->queue[] = self::failed(409, '409', 'Request with this idempotency key is currently being processed; please retry.');
        $this->assertInstanceOf(OutcomeUnknownException::class, self::thrown(fn () => $this->post()));
        $this->assertCount(1, $this->apiCalls());
    }

    public function testADefiniteRejectionIsThrownAtOnce(): void
    {
        $this->queue[] = self::failed(400, '02');
        $e = self::thrown(fn () => $this->post());
        $this->assertInstanceOf(NombaException::class, $e);
        $this->assertSame([400, '02'], [$e->status, $e->nombaCode]);
        $this->assertCount(1, $this->apiCalls());
    }

    public function testA429IsRetriedAndStaysAPlainNombaException(): void
    {
        array_push($this->queue, self::failed(429), self::failed(429), self::failed(429));
        $e = self::thrown(fn () => $this->post());
        $this->assertInstanceOf(NombaException::class, $e);
        $this->assertCount(3, $this->apiCalls());
    }

    public function testAGetThatKeepsFailingThrowsThePlainErrorAfterRetries(): void
    {
        array_push($this->queue, self::failed(500), self::failed(500), self::failed(500));
        $this->assertInstanceOf(NombaException::class, self::thrown(fn () => $this->nomba->request('GET', '/v1/x')));
        $this->assertCount(3, $this->apiCalls());
    }

    public function testMaxAttemptsDoesNotAffectMutatingCalls(): void
    {
        $this->nomba = $this->client(['maxAttempts' => 5]);
        $this->queue[] = self::failed(500);
        $e = self::thrown(fn () => $this->post());
        $this->assertInstanceOf(OutcomeUnknownException::class, $e);
        $this->assertSame(1, $e->attempts);
        $this->assertCount(1, $this->apiCalls());
    }

    public function testThe401RenewalRetryReusesTheSameKey(): void
    {
        array_push($this->queue, self::failed(401), self::ok(['access_token' => 'at2'] + self::token(1)), self::ok([]));
        $this->post();
        $posted = array_values(array_filter($this->calls, fn ($c) => str_ends_with($c['url'], '/v1/x')));
        $this->assertCount(2, $posted);
        $this->assertNotNull($posted[0]['key']);
        $this->assertSame($posted[0]['key'], $posted[1]['key']);
    }

    public function testAuthCallsHaveNoKeyAndAreOnlyRetriedOn429(): void
    {
        $this->queue = [self::failed(500)];
        $this->assertSame(500, self::thrown(fn () => $this->nomba->issueToken())->getPrevious()->status);
        $this->assertCount(1, $this->calls);
        $this->assertNull($this->calls[0]['key']);
        $this->calls = [];
        $this->queue = [self::failed(429), self::ok(self::token(1))];
        $this->nomba->issueToken();
        $this->assertCount(2, $this->calls);
    }

    public function testTransfersDefaultTheKeyToMerchantTxRefAndItCanBeOverridden(): void
    {
        $t = $this->nomba->transfers;
        $t->bankTransfer(self::TRANSFER);
        $t->bankTransfer(['merchantTxRef' => 'tx-2'] + self::TRANSFER, ['idempotencyKey' => 'override']);
        $t->walletTransfer(['amount' => 1, 'receiverAccountId' => 'r', 'merchantTxRef' => 'tx-3']);
        $t->bankTransferFromSubAccount('sub-1', ['merchantTxRef' => 'tx-4'] + self::TRANSFER);
        $this->assertSame(['tx-1', 'override', 'tx-3', 'tx-4'], $this->keys());
    }

    public function testATransferWhoseOutcomeStaysUnknownReportsItsMerchantTxRef(): void
    {
        $this->queue[] = self::failed(504);
        $e = self::thrown(fn () => $this->nomba->transfers->bankTransfer(['merchantTxRef' => 'tx-9'] + self::TRANSFER));
        $this->assertInstanceOf(OutcomeUnknownException::class, $e);
        $this->assertSame(['tx-9', 1], [$e->idempotencyKey, $e->attempts]);
        $this->assertCount(1, $this->apiCalls());
    }

    public function testA409KeyConflictIsADefiniteError(): void
    {
        $this->queue[] = self::failed(409, '409', 'key already used for another request');
        $e = self::thrown(fn () => $this->post());
        $this->assertSame(NombaException::class, $e::class);
        $this->assertSame(409, $e->status);
        $this->assertCount(1, $this->apiCalls());
    }

    public function testAnUnreadable200OnAMutatingCallIsOutcomeUnknown(): void
    {
        $this->queue[] = [200, '<html>cut off'];
        $this->assertInstanceOf(OutcomeUnknownException::class, self::thrown(fn () => $this->post()));
        $this->assertCount(1, $this->apiCalls());
    }

    public function testAnUnreadableErrorBodyKeepsItsHttpStatus(): void
    {
        $this->queue[] = [400, '<html>bad request</html>'];
        $e = self::thrown(fn () => $this->post());
        $this->assertSame(NombaException::class, $e::class);
        $this->assertSame([400, 'HTTP 400'], [$e->status, $e->description]);
    }

    public function testA408IsUnknownOnAMutatingCallAndRetriedOnAGet(): void
    {
        $this->queue[] = self::failed(408);
        $this->assertInstanceOf(OutcomeUnknownException::class, self::thrown(fn () => $this->post()));
        $this->assertCount(1, $this->apiCalls());
        array_push($this->queue, self::failed(408), self::ok(['done' => true]));
        $this->assertSame(['done' => true], $this->nomba->request('GET', '/v1/x'));
        $this->assertCount(3, $this->apiCalls());
    }

    public function testAnExplicitNullKeyOnATransferKeepsTheMerchantTxRefDefault(): void
    {
        $this->nomba->transfers->walletTransfer(['amount' => 1, 'receiverAccountId' => 'r', 'merchantTxRef' => 'tx-7'], ['idempotencyKey' => null]);
        $this->assertSame(['tx-7'], $this->keys());
    }

    public function testAnInvalidKeyIsRejectedBeforeAnythingIsSent(): void
    {
        foreach (['has space', "new\nline", 'ünïcode'] as $bad) {
            $this->assertStringContainsString('Invalid idempotency key', self::thrown(fn () => $this->post($bad))->getMessage());
        }
        $this->assertSame([], $this->calls);
    }

    public function testAnEmptyKeyMeansGenerateOne(): void
    {
        $this->post('');
        $this->assertMatchesRegularExpression(self::UUID, $this->keys()[0]);
    }

    public function testANumericReferenceIsUsedAsTheKey(): void
    {
        $this->nomba->transfers->walletTransfer(['amount' => 1, 'receiverAccountId' => 'r', 'merchantTxRef' => 12003074001]);
        $this->assertSame(['12003074001'], $this->keys());
    }
}
