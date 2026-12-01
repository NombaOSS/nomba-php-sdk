<?php

declare(strict_types=1);

namespace Nomba\Tests\Transfers\V2;

use Nomba\NombaException;
use Nomba\UnconfirmedOutcomeException;
use Nomba\Tests\TestCase;

final class TransfersTest extends TestCase
{
    private const BANK = ['amount' => 5000, 'accountNumber' => '0123456789', 'accountName' => 'Ada Obi', 'bankCode' => '058', 'merchantTxRef' => 'tx-1', 'narration' => 'rent'];
    private const WALLET = ['amount' => 100, 'receiverAccountId' => '0b0c0d0e-0000-0000-0000-000000000000', 'merchantTxRef' => 'tx-2'];

    private static function processing(): array
    {
        return [201, '{"code":"201","description":"PROCESSING","data":{"status":"PENDING_BILLING"}}'];
    }

    public function testListBanksAndLookupBankAccount(): void
    {
        $banks = [['code' => '058', 'name' => 'GTBank', 'nipCode' => null, 'logo' => '']];
        $this->queue[] = self::ok($banks);
        $this->assertSame($banks, $this->nomba->transfers->listBanks());
        $this->assertSame(['https://api.nomba.com/v1/transfers/banks', 'GET', null], [$this->api()['url'], $this->api()['method'], $this->api()['body']]);
        $this->nomba->transfers->lookupBankAccount(['accountNumber' => '0123456789', 'bankCode' => '058']);
        $this->assertSame(['https://api.nomba.com/v1/transfers/bank/lookup', ['accountNumber' => '0123456789', 'bankCode' => '058']], [$this->api(1)['url'], $this->api(1)['body']]);
    }

    public function testBankTransferPostsToV2(): void
    {
        $this->nomba->transfers->bankTransfer(self::BANK);
        $this->assertSame(['https://api.nomba.com/v2/transfers/bank', 'POST', self::BANK], [$this->api()['url'], $this->api()['method'], $this->api()['body']]);
    }

    public function testOtherTransferMethodsUseTheirPaths(): void
    {
        $this->nomba->transfers->bankTransferFromSubAccount('sub-1', self::BANK);
        $this->nomba->transfers->walletTransfer(self::WALLET);
        $this->nomba->transfers->walletTransferFromSubAccount('sub-1', self::WALLET);
        $this->assertSame([
            'https://api.nomba.com/v2/transfers/bank/sub-1',
            'https://api.nomba.com/v2/transfers/wallet',
            'https://api.nomba.com/v2/transfers/wallet/sub-1',
        ], array_column($this->apiCalls(), 'url'));
    }

    public function testA201ProcessingResponseThrowsUnconfirmedByDefault(): void
    {
        $this->queue[] = [201, '{"code":"201","description":"PROCESSING","message":"Unable to process response, please rely on web hook","status":false,"data":{"status":"PENDING_BILLING"}}'];
        $e = self::thrown(fn () => $this->nomba->transfers->bankTransfer(self::BANK));
        $this->assertInstanceOf(UnconfirmedOutcomeException::class, $e);
        $this->assertSame('201', $e->nombaCode);
    }

    public function testA201ProcessingResponseRunsOnPendingInsteadOfThrowing(): void
    {
        $this->queue[] = [201, '{"code":"201","description":"PROCESSING","data":{"status":"PENDING_BILLING"}}'];
        $result = $this->nomba->transfers->bankTransfer(self::BANK, ['onPending' => fn ($data) => $data]);
        $this->assertSame(['status' => 'PENDING_BILLING'], $result);
    }

    public function testARefundedTransferIsReturned(): void
    {
        $this->queue[] = self::ok(['id' => 'API-TRANSFER-1', 'status' => 'REFUND']);
        $this->assertSame(['id' => 'API-TRANSFER-1', 'status' => 'REFUND'], $this->nomba->transfers->walletTransfer(self::WALLET));
    }

    public function testARealFailureStillThrows(): void
    {
        $this->queue[] = self::failed(400, '02', 'amount can not be null');
        $this->assertInstanceOf(NombaException::class, self::thrown(fn () => $this->nomba->transfers->bankTransfer(self::BANK)));
    }

    public function testCode201IsStillAnErrorOnEndpointsThatDoNotAcceptIt(): void
    {
        $this->queue[] = [201, '{"code":"201","description":"PROCESSING","data":{}}'];
        $this->assertSame('201', self::thrown(fn () => $this->nomba->transfers->listBanks())->nombaCode);
    }

    public function testA401IsRenewedAndRetriedOnceWithTheIdenticalBody(): void
    {
        array_push($this->queue, self::failed(401, '401', 'Unauthorized'), self::ok(['access_token' => 'at2'] + self::token(1)), self::ok(['status' => 'SUCCESS', 'id' => 'x']));
        $this->assertSame(['status' => 'SUCCESS', 'id' => 'x'], $this->nomba->transfers->bankTransfer(self::BANK));
        $this->assertCount(4, $this->calls);
        $this->assertSame($this->calls[1]['raw'], $this->calls[3]['raw']);
        $this->assertSame('tx-1', $this->calls[3]['body']['merchantTxRef']);
    }

    public function testBadPathIdsAreRejected(): void
    {
        $this->assertRejectsBadIds(
            fn ($id) => $this->nomba->transfers->bankTransferFromSubAccount($id, self::BANK),
            fn ($id) => $this->nomba->transfers->walletTransferFromSubAccount($id, self::WALLET),
        );
    }

    public function testBodyCode200FromTheBankTransferGuideIsASuccess(): void
    {
        $this->queue[] = [200, '{"code":"200","description":"SUCCESS","status":true,"data":{"id":"API-TRANSFER-1","status":"PENDING_BILLING","amount":1.0}}'];
        $result = $this->nomba->transfers->bankTransfer(self::BANK);
        $this->assertSame(['API-TRANSFER-1', 'PENDING_BILLING'], [$result['id'], $result['status']]);
    }

    public function testAMissingMerchantTxRefIsGenerated(): void
    {
        $params = self::WALLET;
        unset($params['merchantTxRef']);
        $this->nomba->transfers->walletTransfer($params);
        $call = $this->api();
        $this->assertMatchesRegularExpression(self::UUID, $call['key']);
        $this->assertSame($call['key'], $call['body']['merchantTxRef']);
    }

    public function testEveryTransferMethodTreats201AsPending(): void
    {
        array_push($this->queue, self::processing(), self::processing(), self::processing());
        $onPending = ['onPending' => fn ($data) => $data];
        $results = [
            $this->nomba->transfers->bankTransferFromSubAccount('sub-1', self::BANK, $onPending),
            $this->nomba->transfers->walletTransfer(self::WALLET, $onPending),
            $this->nomba->transfers->walletTransferFromSubAccount('sub-1', self::WALLET, $onPending),
        ];
        $this->assertSame(array_fill(0, 3, ['status' => 'PENDING_BILLING']), $results);
    }
}
