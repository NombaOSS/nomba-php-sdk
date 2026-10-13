<?php

declare(strict_types=1);

namespace Nomba\Tests\GlobalPayout\V1;

use Nomba\IdempotencyKeyAbsentException;
use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Tests\TestCase;

final class GlobalPayoutTest extends TestCase
{
    private const TRANSFER = [
        'amount' => 250,
        'sourceCurrency' => 'USD',
        'destinationCurrency' => 'USD',
        'receiverName' => 'John Cena',
        'accountNumber' => '0903086112',
        'institutionName' => 'Mpesa',
        'sourceCountryIsoCode' => 'CD',
        'destinationCountryIsoCode' => 'CD',
        'paymentMethod' => 'MobileMoney',
        'accountType' => 'INDIVIDUAL',
    ];

    public function testReadEndpointsHitTheirPathsAndQueries(): void
    {
        $this->queue[] = self::ok(['rates' => [['exchangeRateId' => 'r1']]]);
        $p = $this->nomba->globalPayout;
        $this->assertSame([['exchangeRateId' => 'r1']], $p->exchangeRates(['from' => 'EUR', 'to' => 'USD']));
        $p->listAccounts();
        $p->getAccount('66bc');
        $p->listSandboxAccounts();
        $p->getSandboxAccount('sandbox-acc-cad-001');
        $p->institutionProviders(['isMobileMoney' => false, 'countryIsoCode' => 'US']);
        $p->paymentMethods(['destinationCountryIsoCode' => 'CA']);
        $p->getTransaction('01kj9');
        $base = 'https://api.nomba.com/v1';
        $this->assertSame([
            "$base/global-payout/exchange-rates?from=EUR&to=USD",
            "$base/global-payout/accounts",
            "$base/global-payout/accounts/66bc",
            "$base/sandbox/global-payout/accounts",
            "$base/sandbox/global-payout/accounts/sandbox-acc-cad-001",
            "$base/global-payout/bank/providers?isMobileMoney=false&countryIsoCode=US",
            "$base/global-payout/payment-methods?destinationCountryIsoCode=CA",
            "$base/global-payout/transactions/01kj9",
        ], array_column($this->apiCalls(), 'url'));
    }

    public function testTheLegacyStatusFalseFlagOnA00ResponseIsNotAnError(): void
    {
        $this->queue[] = [200, '{"code":"00","description":"Success","status":false,"data":[]}'];
        $this->assertSame([], $this->nomba->globalPayout->listAccounts());
    }

    public function testConvertPostsTheBody(): void
    {
        $params = ['amount' => 15, 'currency' => 'USD', 'destinationCurrency' => 'EUR', 'transactionType' => 'EXCHANGE'];
        $this->nomba->globalPayout->convert($params);
        $this->assertSame(['POST', 'https://api.nomba.com/v1/global-payout/money/convert', $params], [$this->api()['method'], $this->api()['url'], $this->api()['body']]);
    }

    public function testAuthorizeTransferSendsABodyKeyMatchingTheHeader(): void
    {
        $this->nomba->globalPayout->authorizeTransfer(self::TRANSFER + ['idempotencyKey' => 'mine']);
        $call = $this->api();
        $this->assertSame('https://api.nomba.com/v1/global-payout/transfer/authorize', $call['url']);
        $this->assertSame(self::TRANSFER + ['idempotencyKey' => 'mine'], $call['body']);
        $this->assertSame('mine', $call['key']);
    }

    public function testAuthorizeExchangeKeepsTheCallersKeyAndA409ReportsIt(): void
    {
        $this->queue[] = self::failed(409, '409', 'currently being processed; please retry');
        $e = self::thrown(fn () => $this->nomba->globalPayout->authorizeExchange([
            'amount' => 1,
            'sourceCurrency' => 'USD',
            'destinationCurrency' => 'CDF',
            'senderName' => 'A',
            'receiverName' => 'A',
            'sourceCountryIsoCode' => 'CD',
            'destinationCountryIsoCode' => 'CD',
            'idempotencyKey' => 'mine',
        ]));
        $this->assertInstanceOf(OutcomeUnknownException::class, $e);
        $this->assertSame('mine', $e->idempotencyKey);
        $this->assertCount(2, $this->calls);
        $this->assertSame('https://api.nomba.com/v1/global-payout/exchange/authorize', $this->api()['url']);
        $this->assertSame('mine', $this->api()['body']['idempotencyKey']);
    }

    public function testAMissingOrEmptyKeyThrowsBeforeAnythingIsSent(): void
    {
        foreach ([self::TRANSFER, self::TRANSFER + ['idempotencyKey' => '']] as $params) {
            $e = self::thrown(fn () => $this->nomba->globalPayout->authorizeTransfer($params));
            $this->assertInstanceOf(IdempotencyKeyAbsentException::class, $e);
            $this->assertSame(['idempotencyKey', '/v1/global-payout/transfer/authorize'], [$e->field, $e->path]);
        }
        $this->assertSame([], $this->apiCalls());
    }

    public function testAKeyOfLiteralZeroIsAValidKeyNotAnAbsentOne(): void
    {
        $this->nomba->globalPayout->authorizeTransfer(self::TRANSFER + ['idempotencyKey' => '0']);
        $this->assertSame('0', $this->api()['body']['idempotencyKey']);
    }
}
