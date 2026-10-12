<?php

declare(strict_types=1);

namespace Nomba\Tests;

use Nomba\Outcome;
use Nomba\UnconfirmedOutcomeException;
use PHPUnit\Framework\TestCase;

final class OutcomeTest extends TestCase
{
    public function testACodeOutsidePendingCodesIsASuccess(): void
    {
        $this->assertSame(['x' => 1], Outcome::settle('POST', '/p', '00', ['x' => 1], ['201'], null, null, 'k'));
    }

    public function testAPendingCodeThrowsByDefault(): void
    {
        $e = null;
        try {
            Outcome::settle('POST', '/p', '201', ['status' => 'PENDING_BILLING'], ['201'], null, null, 'k');
        } catch (UnconfirmedOutcomeException $caught) {
            $e = $caught;
        }
        $this->assertInstanceOf(UnconfirmedOutcomeException::class, $e);
        $this->assertSame(['POST', '/p', '201', 'k'], [$e->method, $e->path, $e->nombaCode, $e->idempotencyKey]);
    }

    public function testOnPendingRunsInsteadOfThrowing(): void
    {
        $result = Outcome::settle('POST', '/p', '201', ['status' => 'PENDING_BILLING'], ['201'], null, fn ($data) => $data, 'k');
        $this->assertSame(['status' => 'PENDING_BILLING'], $result);
    }

    public function testOnSuccessRunsForASuccessCode(): void
    {
        $result = Outcome::settle('POST', '/p', '00', ['id' => 1], ['201'], fn ($data) => $data['id'], null, null);
        $this->assertSame(1, $result);
    }
}
