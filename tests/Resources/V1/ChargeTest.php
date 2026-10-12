<?php

declare(strict_types=1);

namespace Nomba\Tests\Resources\V1;

use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Tests\TestCase;

final class ChargeTest extends TestCase
{
    private const BASE = 'https://api.nomba.com/v1/checkout';

    private function triples(): array
    {
        return array_map(fn ($c) => [$c['url'], $c['method'], $c['body']], $this->apiCalls());
    }

    public function testGetOrderEncodesTheReference(): void
    {
        $this->nomba->charge->getOrder('ref/1');
        $this->assertSame([[self::BASE . '/order/ref%2F1', 'GET', null]], $this->triples());
    }

    public function testFetchFlashAccount(): void
    {
        $this->nomba->charge->fetchFlashAccount('ref-1');
        $this->assertSame([[self::BASE . '/get-checkout-kta/ref-1', 'GET', null]], $this->triples());
    }

    public function testGetSavedCardsSendsTheOtpAsAQueryParam(): void
    {
        $this->nomba->charge->getSavedCards('ref-1', '123456');
        $this->assertSame([[self::BASE . '/user-card/ref-1?otp=123456', 'GET', null]], $this->triples());
    }

    public function testSubmitCardDetailsJsonEncodesACardArray(): void
    {
        $card = ['cardCVV' => 11, 'cardExpiryMonth' => 3, 'cardExpiryYear' => 2050, 'cardNumber' => '5190752909999995', 'cardPin' => 1111];
        $device = ['deviceChannel' => 'Browser', 'httpBrowserJavaEnabled' => false];
        $this->nomba->charge->submitCardDetails(['cardDetails' => $card, 'key' => '', 'orderReference' => 'ref-1', 'saveCard' => true, 'deviceInformation' => $device]);
        $this->assertSame([[self::BASE . '/checkout-card-detail', 'POST', [
            'cardDetails' => '{"cardCVV":11,"cardExpiryMonth":3,"cardExpiryYear":2050,"cardNumber":"5190752909999995","cardPin":1111}',
            'key' => '',
            'orderReference' => 'ref-1',
            'saveCard' => true,
            'deviceInformation' => $device,
        ]]], $this->triples());
    }

    public function testSubmitCardDetailsPassesAPreparedStringThrough(): void
    {
        $params = ['cardDetails' => 'ciphertext', 'key' => 'k', 'orderReference' => 'ref-1'];
        $this->nomba->charge->submitCardDetails($params);
        $this->assertSame($params, $this->api()['body']);
    }

    public function testOtpResendAndTransactionDetailsPostTheirBodies(): void
    {
        $this->nomba->charge->submitCardOtp(['otp' => '9999', 'orderReference' => 'ref-1', 'transactionId' => 'tx-1']);
        $this->nomba->charge->resendOtp('ref-1');
        $this->nomba->charge->fetchTransactionDetails('ref-1');
        $this->assertSame([
            [self::BASE . '/checkout-card-otp', 'POST', ['otp' => '9999', 'orderReference' => 'ref-1', 'transactionId' => 'tx-1']],
            [self::BASE . '/resend-otp', 'POST', ['orderReference' => 'ref-1']],
            [self::BASE . '/confirm-transaction-receipt', 'POST', ['orderReference' => 'ref-1']],
        ], $this->triples());
    }

    public function testCancelTransaction(): void
    {
        $this->nomba->charge->cancelTransaction(['transactionId' => 'tx-1', 'forceCancel' => false]);
        $this->assertSame([[self::BASE . '/transaction/cancel', 'POST', ['transactionId' => 'tx-1', 'forceCancel' => false]]], $this->triples());
    }

    public function testTheSavedCardOtpEndpoints(): void
    {
        $this->nomba->charge->requestSavedCardsOtp('ref-1');
        $this->nomba->charge->requestSaveCardOtp(['orderReference' => 'ref-1', 'phoneNumber' => '0800']);
        $this->nomba->charge->submitSaveCardOtp(['orderReference' => 'ref-1', 'phoneNumber' => '0800', 'otp' => '1']);
        $this->assertSame([
            [self::BASE . '/user-card/saved-card/auth', 'POST', ['orderReference' => 'ref-1']],
            [self::BASE . '/user-card/auth', 'POST', ['orderReference' => 'ref-1', 'phoneNumber' => '0800']],
            [self::BASE . '/user-card', 'POST', ['orderReference' => 'ref-1', 'phoneNumber' => '0800', 'otp' => '1']],
        ], $this->triples());
    }

    public function testChargeEndpointsKeepV1CheckoutInTheSandbox(): void
    {
        $this->client(['environment' => 'sandbox'])->charge->resendOtp('ref-1');
        $this->assertSame('https://sandbox.nomba.com/v1/checkout/resend-otp', $this->api()['url']);
    }

    public function testBadPathIdsAreRejected(): void
    {
        $this->assertRejectsBadIds(
            fn ($id) => $this->nomba->charge->getOrder($id),
            fn ($id) => $this->nomba->charge->fetchFlashAccount($id),
            fn ($id) => $this->nomba->charge->getSavedCards($id, '1'),
        );
    }
}
