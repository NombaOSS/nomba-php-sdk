<?php

declare(strict_types=1);

namespace Nomba\Tests\DirectDebits\V1;

use Nomba\NombaException;
use Nomba\OutcomeUnknownException;
use Nomba\Tests\TestCase;

final class DirectDebitsTest extends TestCase
{
    private const CREATE = [
        'customerAccountNumber' => '0212343456',
        'bankCode' => '101',
        'customerName' => 'Kolapo Ojo',
        'customerAccountName' => 'Kolapo Ojo',
        'amount' => 100,
        'frequency' => 'WEEKLY',
        'merchantReference' => '12003074001',
        'startDate' => '2025-08-29T14:58',
        'endDate' => '2025-08-30T10:40',
        'customerEmail' => 'kolapo@gmail.com',
    ];

    private static function mandateReply(array $body): array
    {
        return [200, json_encode($body)];
    }

    public function testCreateMandateReadsTheResponseCodeEnvelopeAndDefaultsTheKey(): void
    {
        $data = ['mandateId' => 'm-1', 'merchantReference' => '12003074001', 'phoneNumber' => '0807', 'description' => 'Pay N50'];
        $this->queue[] = self::mandateReply(['responseMessage' => 'Success', 'responseCode' => '00', 'data' => $data]);
        $this->assertSame($data, $this->nomba->directDebits->createMandate(self::CREATE));
        $call = $this->api();
        $this->assertSame(['https://api.nomba.com/v1/direct-debits', 'POST', self::CREATE, '12003074001'], [$call['url'], $call['method'], $call['body'], $call['key']]);
    }

    public function testCreateMandateReportsAResponseCodeFailure(): void
    {
        $this->queue[] = self::mandateReply(['responseCode' => '01', 'responseMessage' => 'Invalid bank code']);
        $e = self::thrown(fn () => $this->nomba->directDebits->createMandate(self::CREATE));
        $this->assertInstanceOf(NombaException::class, $e);
        $this->assertSame(['01', 'Invalid bank code'], [$e->nombaCode, $e->description]);
    }

    public function testGetMandateStatus(): void
    {
        $this->nomba->directDebits->getMandateStatus('m-1');
        $this->assertSame(['GET', 'https://api.nomba.com/v1/direct-debits/status?mandateId=m-1'], [$this->api()['method'], $this->api()['url']]);
    }

    public function testDebitMandateGeneratesAKeyInsteadOfReusingMandateId(): void
    {
        $this->nomba->directDebits->debitMandate(['mandateId' => 'm-1', 'amount' => '110.00']);
        $call = $this->api();
        $this->assertSame(['https://api.nomba.com/v1/direct-debits/debit-mandate', 'POST', ['mandateId' => 'm-1', 'amount' => '110.00']], [$call['url'], $call['method'], $call['body']]);
        $this->assertMatchesRegularExpression(self::UUID, $call['key']);
    }

    public function testListMandatesSendsPagingAndFiltersAsQuery(): void
    {
        $this->nomba->directDebits->listMandates(['page' => 0, 'pageSize' => 20, 'status' => 'Active', 'from' => '2025-08-01', 'to' => '2025-08-31']);
        $this->assertSame('https://api.nomba.com/v1/direct-debits/mandates?page=0&pageSize=20&status=Active&from=2025-08-01&to=2025-08-31', $this->api()['url']);
    }

    public function testUpdateMandateStatusSendsAPutWithAGeneratedKey(): void
    {
        $this->nomba->directDebits->updateMandateStatus(['mandateId' => 'm-1', 'status' => 'SUSPEND']);
        $call = $this->api();
        $this->assertSame(['https://api.nomba.com/v1/direct-debits/update-status', 'PUT', ['mandateId' => 'm-1', 'status' => 'SUSPEND']], [$call['url'], $call['method'], $call['body']]);
        $this->assertMatchesRegularExpression(self::UUID, $call['key']);
    }

    public function testAnExplicitKeyOverridesTheDefaultOnEveryMutatingCall(): void
    {
        $this->queue[] = self::mandateReply(['responseCode' => '00', 'responseMessage' => 'Success', 'data' => []]);
        $this->nomba->directDebits->createMandate(self::CREATE, 'override');
        $this->nomba->directDebits->debitMandate(['mandateId' => 'm-1', 'amount' => '1'], 'override');
        $this->nomba->directDebits->updateMandateStatus(['mandateId' => 'm-1', 'status' => 'ACTIVE'], 'override');
        $this->assertSame(['override', 'override', 'override'], array_column($this->apiCalls(), 'key'));
    }

    public function testA5xxOnAMutatingCallIsNotRetried(): void
    {
        $this->queue[] = [500, '{"responseCode":"500","responseMessage":"err"}'];
        self::thrown(fn () => $this->nomba->directDebits->createMandate(self::CREATE));
        $this->assertCount(2, $this->calls); // token issue + the one failed attempt
    }

    public function testA401RetryStillReadsTheResponseCodeEnvelope(): void
    {
        array_push(
            $this->queue,
            self::failed(401, '401', 'Unauthorized'),
            self::ok(['access_token' => 'at2'] + self::token(1)),
            self::mandateReply(['responseCode' => '00', 'responseMessage' => 'Success', 'data' => ['mandateId' => 'm-1']]),
        );
        $this->assertSame(['mandateId' => 'm-1'], $this->nomba->directDebits->createMandate(self::CREATE));
    }
}
