<?php

declare(strict_types=1);

namespace Nomba\Tests\Resources\V1;

use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Tests\TestCase;

final class CheckoutTest extends TestCase
{
    private const ORDER = [
        'orderReference' => 'ref-1',
        'callbackUrl' => 'https://example.com/cb',
        'customerEmail' => 'a@b.com',
        'amount' => 5000,
        'currency' => 'NGN',
        'allowedPaymentMethods' => ['Card'],
        'orderMetaData' => ['invoice' => '42'],
    ];

    private function triple(int $n = 0): array
    {
        $c = $this->api($n);
        return [$c['url'], $c['method'], $c['body']];
    }

    public function testCreateOrderPostsOrderAndTokenizeCard(): void
    {
        $this->queue[] = self::ok(['checkoutLink' => 'https://pay', 'orderReference' => 'uuid']);
        $this->assertSame(['checkoutLink' => 'https://pay', 'orderReference' => 'uuid'], $this->nomba->checkout->createOrder(['order' => self::ORDER, 'tokenizeCard' => true]));
        $this->assertSame(['https://api.nomba.com/v1/checkout/order', 'POST', ['order' => self::ORDER, 'tokenizeCard' => true]], $this->triple());
    }

    public function testFetchTransactionSendsIdTypeAndIdAsQuery(): void
    {
        $this->nomba->checkout->fetchTransaction(['idType' => 'ORDER_REFERENCE', 'id' => 'ref-1']);
        $this->assertSame(['https://api.nomba.com/v1/checkout/transaction?idType=ORDER_REFERENCE&id=ref-1', 'GET', null], $this->triple());
    }

    public function testCancelOrder(): void
    {
        $this->nomba->checkout->cancelOrder('ref-1');
        $this->assertSame(['https://api.nomba.com/v1/checkout/order/cancel', 'POST', ['orderReference' => 'ref-1']], $this->triple());
    }

    public function testRefund(): void
    {
        $params = ['transactionId' => 'tx-1', 'amount' => 100, 'accountNumber' => '0123456789', 'bankCode' => '058'];
        $this->nomba->checkout->refund($params);
        $this->assertSame(['https://api.nomba.com/v1/checkout/refund', 'POST', $params], $this->triple());
    }

    public function testChargeTokenizedCard(): void
    {
        $this->nomba->checkout->chargeTokenizedCard(['tokenKey' => 'tk', 'order' => self::ORDER]);
        $this->assertSame(['https://api.nomba.com/v1/checkout/tokenized-card-payment', 'POST', ['tokenKey' => 'tk', 'order' => self::ORDER]], $this->triple());
    }

    public function testListTokenizedCardsSendsFiltersAsQuery(): void
    {
        $this->nomba->checkout->listTokenizedCards(['customerEmail' => 'a@b.com', 'page' => 2]);
        $this->assertSame(['https://api.nomba.com/v1/checkout/tokenized-card-data?customerEmail=a%40b.com&page=2', 'GET', null], $this->triple());
    }

    public function testUpdateTokenizedCardPostsToTheListPath(): void
    {
        $params = ['tokenKey' => 'tk', 'currentEmailAddress' => 'a@b.com', 'newEmailAddress' => 'c@d.com'];
        $this->nomba->checkout->updateTokenizedCard($params);
        $this->assertSame(['https://api.nomba.com/v1/checkout/tokenized-card-data', 'POST', $params], $this->triple());
    }

    public function testDeleteTokenizedCardSendsADeleteWithAJsonBody(): void
    {
        $this->nomba->checkout->deleteTokenizedCard('tk');
        $this->assertSame(['https://api.nomba.com/v1/checkout/tokenized-card-data', 'DELETE', ['tokenKey' => 'tk']], $this->triple());
    }

    public function testSandboxUsesTheSameV1CheckoutPaths(): void
    {
        $nomba = $this->client(['environment' => 'sandbox']);
        $nomba->checkout->createOrder(['order' => self::ORDER]);
        $nomba->checkout->fetchTransaction(['id' => 'x']);
        $nomba->checkout->refund(['transactionId' => 'tx']);
        $nomba->checkout->cancelOrder('ref-1');
        $nomba->checkout->deleteTokenizedCard('tk');
        $this->assertSame([
            'https://sandbox.nomba.com/v1/checkout/order',
            'https://sandbox.nomba.com/v1/checkout/transaction?id=x',
            'https://sandbox.nomba.com/v1/checkout/refund',
            'https://sandbox.nomba.com/v1/checkout/order/cancel',
            'https://sandbox.nomba.com/v1/checkout/tokenized-card-data',
        ], array_column($this->apiCalls(), 'url'));
    }

    public function testIterateTokenizedCardsFollowsNextPageAndStopsAt0(): void
    {
        array_push($this->queue, self::ok(['nextPage' => '1', 'tokenizedCardDataList' => [['tokenKey' => 'a']]]), self::ok(['nextPage' => '0', 'tokenizedCardDataList' => [['tokenKey' => 'b']]]));
        $keys = array_column(iterator_to_array($this->nomba->checkout->iterateTokenizedCards(['customerEmail' => 'a@b.com']), false), 'tokenKey');
        $this->assertSame(['a', 'b'], $keys);
        $this->assertSame('https://api.nomba.com/v1/checkout/tokenized-card-data?customerEmail=a%40b.com', $this->api(0)['url']);
        $this->assertSame('https://api.nomba.com/v1/checkout/tokenized-card-data?customerEmail=a%40b.com&page=1', $this->api(1)['url']);
    }

    public function testCreateOrderDefaultsTheKeyToOrderReferenceAndItCanBeOverridden(): void
    {
        $order = ['orderReference' => 'ref-42'] + self::ORDER;
        $this->nomba->checkout->createOrder(['order' => $order]);
        $this->nomba->checkout->createOrder(['order' => $order], 'override');
        $this->assertSame(['ref-42', 'override'], array_column($this->apiCalls(), 'key'));
    }

    public function testCreateOrderFallsBackToAGeneratedKeyWithoutOrderReference(): void
    {
        $order = self::ORDER;
        unset($order['orderReference']);
        $this->nomba->checkout->createOrder(['order' => $order]);
        $this->assertMatchesRegularExpression(self::UUID, $this->api()['key']);
    }
}
