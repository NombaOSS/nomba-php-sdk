<?php

declare(strict_types=1);

namespace Nomba\Tests;

use Nomba\Webhook;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    // The signed example from the webhook guide's Go sample (docs/api-basics/webhook).
    private const BODY = '{"event_type":"payment_success","requestId":"45f2dc2d-d559-4773-bba3-2d5ec17b2e20","data":{"merchant":{"walletId":"6756ff80aafe04a795f18b38","walletBalance":6052,"userId":"b7b10e81-e57d-41d0-8fdc-f4e23a132bbf"},"terminal":{},"transaction":{"aliasAccountNumber":"5343270516","fee":5,"type":"vact_transfer","transactionId":"API-VACT_TRA-B7B10-0435b274-807a-4bc7-8abe-9dbb4548fd7a","responseCode":"","transactionAmount":10,"time":"2025-09-29T10:51:44Z"},"customer":{"bankCode":"090645","senderName":"Habiblahi Hamzat"}}}';
    private const SIG = 'Kt9095hQxfgmVbx6iz7G2tPhHdbdXgLlyY/mf35sptw=';
    private const TS = '2025-09-29T10:51:44Z';
    private const SECRET = 'HkatexKDZg7CLWy96q5sfrVHSvtoz92B';

    public function testAcceptsDocumentedWebhookRawOrDecoded(): void
    {
        $this->assertTrue(Webhook::verify(self::BODY, self::SIG, self::TS, self::SECRET));
        $this->assertTrue(Webhook::verify(json_decode(self::BODY, true), self::SIG, self::TS, self::SECRET));
        $this->assertTrue(Webhook::verify(self::BODY, strtoupper(self::SIG), self::TS, self::SECRET));
    }

    public function testRejectsTampering(): void
    {
        $this->assertFalse(Webhook::verify(self::BODY, self::SIG, self::TS, 'other'));
        $this->assertFalse(Webhook::verify(self::BODY, self::SIG, '2025-09-29T10:51:45Z', self::SECRET));
        $this->assertFalse(Webhook::verify(self::BODY, 'short', self::TS, self::SECRET));
        $this->assertFalse(Webhook::verify(str_replace('vact_transfer', 'other', self::BODY), self::SIG, self::TS, self::SECRET));
    }

    public function testNullResponseCodeSignedAsEmpty(): void
    {
        $event = json_decode(self::BODY, true);
        $event['data']['transaction']['responseCode'] = 'null';
        $this->assertTrue(Webhook::verify($event, self::SIG, self::TS, self::SECRET));
    }

    public function testMissingSignatureOrBadBodyReturnsFalse(): void
    {
        $this->assertFalse(Webhook::verify(self::BODY, null, self::TS, self::SECRET));
        $this->assertFalse(Webhook::verify('not json', self::SIG, self::TS, self::SECRET));
        $this->assertFalse(Webhook::verify('null', self::SIG, self::TS, self::SECRET));
    }
}
