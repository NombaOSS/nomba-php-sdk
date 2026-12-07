<?php

declare(strict_types=1);

namespace Nomba\Tests;

use Nomba\MemoryTokenStore;
use Nomba\NombaException;
use Nomba\TokenException;
use Nomba\TokenLock;
use Nomba\TokenStore;

final class ClientTest extends TestCase
{
    protected const TOKEN_FIRST = false;

    public function testIssueTokenSendsCredentialsWithAccountIdAndNoAuthorization(): void
    {
        $this->queue = [self::ok(self::token(1))];
        $this->assertSame('at1', $this->nomba->issueToken()['access_token']);
        $call = $this->calls[0];
        $this->assertSame(['POST', 'https://api.nomba.com/v1/auth/token/issue'], [$call['method'], $call['url']]);
        $this->assertSame(['accountId' => 'acc-1', 'Content-Type' => 'application/json'], self::withoutSdkVersionHeader($call['headers']));
        $this->assertSame(['grant_type' => 'client_credentials', 'client_id' => 'cid', 'client_secret' => 'secret'], $call['body']);
    }

    public function testSendsTheInstalledPackageVersion(): void
    {
        $this->nomba->issueToken();
        $expected = ltrim((string) \Composer\InstalledVersions::getPrettyVersion('nomba/nomba-php-sdk'), 'v');
        $this->assertNotSame('', $expected);
        $this->assertSame($expected, $this->calls[0]['headers']['X-Nomba-Php-Sdk-Version']);
    }

    public function testSandboxUsesTheSandboxBaseUrl(): void
    {
        $this->queue = [self::ok(self::token(1))];
        $this->client(['environment' => 'sandbox'])->issueToken();
        $this->assertSame('https://sandbox.nomba.com/v1/auth/token/issue', $this->calls[0]['url']);
    }

    public function testRequestIssuesATokenOnceThenSendsItAsBearer(): void
    {
        $this->queue = [self::ok(self::token(1)), self::ok(['n' => 1]), self::ok(['n' => 2])];
        $this->nomba->request('GET', '/v1/a');
        $this->nomba->request('GET', '/v1/b');
        $this->assertCount(3, $this->calls);
        $this->assertSame(['accountId' => 'acc-1', 'Authorization' => 'Bearer at1'], self::withoutSdkVersionHeader($this->calls[1]['headers']));
        $this->assertNull($this->calls[1]['raw']);
    }

    public function testRefreshesWithTheOldTokenWithin5MinutesOfExpiry(): void
    {
        $this->queue = [self::ok(self::token(1, 4)), self::ok(self::token(2)), self::ok([])];
        $this->nomba->issueToken();
        $this->nomba->request('GET', '/v1/a');
        $refresh = $this->calls[1];
        $this->assertSame('https://api.nomba.com/v1/auth/token/refresh', $refresh['url']);
        $this->assertSame(['accountId' => 'acc-1', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer at1'], self::withoutSdkVersionHeader($refresh['headers']));
        $this->assertSame(['grant_type' => 'refresh_token', 'refresh_token' => 'rt1'], $refresh['body']);
        $this->assertSame('Bearer at2', $this->calls[2]['headers']['Authorization']);
    }

    public function testFallsBackToIssuingIfRefreshIsRejected(): void
    {
        $this->queue = [self::ok(self::token(1, 1)), self::failed(401, '02', 'Token expired'), self::ok(self::token(2)), self::ok([])];
        $this->nomba->issueToken();
        $this->nomba->request('GET', '/v1/a');
        $this->assertSame('https://api.nomba.com/v1/auth/token/issue', $this->calls[2]['url']);
        $this->assertSame('Bearer at2', $this->calls[3]['headers']['Authorization']);
    }

    public function testRefreshTokenRefreshesTheCurrentlyStoredToken(): void
    {
        $this->queue = [self::ok(self::token(1)), self::ok(self::token(2))];
        $this->nomba->issueToken();
        $result = $this->nomba->refreshToken();
        $this->assertSame('at2', $result['access_token']);
        $this->assertSame('https://api.nomba.com/v1/auth/token/refresh', $this->calls[1]['url']);
    }

    public function testRefreshTokenThrowsWithoutAnExistingToken(): void
    {
        $e = self::thrown(fn () => $this->nomba->refreshToken());
        $this->assertInstanceOf(\LogicException::class, $e);
        $this->assertStringContainsString('issueToken', $e->getMessage());
        $this->assertSame([], $this->calls);
    }

    public function testARefreshNetworkErrorWrapsInTokenException(): void
    {
        // A 1-minute token is within the 5-minute refresh margin, so the next request refreshes it.
        $this->queue = [self::ok(self::token(1, 1)), self::network()];
        $this->nomba->issueToken();
        $e = self::thrown(fn () => $this->nomba->request('GET', '/v1/a'));
        $this->assertInstanceOf(TokenException::class, $e);
        $this->assertStringContainsString('Network error', $e->getPrevious()->getMessage());
    }

    public function testAnotherInstanceRenewingWhileWaitingForTheLockIsAdopted(): void
    {
        // get() stands in for two reads of a shared store: the first (outside the lock) sees a token about
        // to expire; the second (after acquiring the lock) sees one another instance already renewed.
        $store = new class implements TokenStore {
            private int $reads = 0;

            public function get(): ?array
            {
                return ++$this->reads === 1
                    ? ['businessId' => 'biz', 'access_token' => 'at1', 'refresh_token' => 'rt1', 'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', time() + 60)]
                    : ['businessId' => 'biz', 'access_token' => 'at2', 'refresh_token' => 'rt2', 'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', time() + 1800)];
            }

            public function set(array $token): void
            {
            }

            public function clear(): void
            {
            }
        };
        $nomba = $this->client(['tokenStore' => $store]);
        $this->queue = [self::ok(['done' => true])];
        $this->assertSame(['done' => true], $nomba->request('GET', '/v1/a'));
        $this->assertCount(1, $this->calls, 'no issue/refresh call: the other instance\'s token was adopted');
        $this->assertSame('Bearer at2', $this->calls[0]['headers']['Authorization']);
    }

    public function testRevokeTokenIsANoOpWithoutAnExistingToken(): void
    {
        $this->nomba->revokeToken();
        $this->assertSame([], $this->calls);
    }

    public function testRevokeTokenReportsAStoreClearFailureButStillSucceeds(): void
    {
        $errors = [];
        $store = new class implements TokenStore {
            public function get(): ?array
            {
                return ['businessId' => 'biz', 'access_token' => 'at1', 'refresh_token' => 'rt1', 'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', time() + 1800)];
            }

            public function set(array $token): void
            {
            }

            public function clear(): void
            {
                throw new \RuntimeException('store down');
            }
        };
        $nomba = $this->client(['tokenStore' => $store, 'onStoreError' => function (\Throwable $e) use (&$errors) {
            $errors[] = $e;
        }]);
        $this->queue = [[200, '{"code":"00","description":"Token revoked successfully"}']];
        $nomba->revokeToken();
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('store down', $errors[0]->getMessage());
    }

    public function testRevokeSendsClientIdAndAccessTokenThenTheNextRequestReissues(): void
    {
        $this->queue = [self::ok(self::token(1)), [200, '{"code":"00","description":"Token revoked successfully"}'], self::ok(self::token(2)), self::ok([])];
        $this->nomba->issueToken();
        $this->nomba->revokeToken();
        $this->assertSame('https://api.nomba.com/v1/auth/token/revoke', $this->calls[1]['url']);
        $this->assertSame(['clientId' => 'cid', 'access_token' => 'at1'], $this->calls[1]['body']);
        $this->nomba->request('GET', '/v1/a');
        $this->assertSame('https://api.nomba.com/v1/auth/token/issue', $this->calls[2]['url']);
        $this->assertSame('Bearer at2', $this->calls[3]['headers']['Authorization']);
    }

    public function testA401TriggersOneRefreshAndARetry(): void
    {
        $this->queue = [self::ok(self::token(1)), self::failed(401, '401', 'Unauthorized'), self::ok(self::token(2)), self::ok(['done' => true])];
        $this->nomba->issueToken();
        $this->assertSame(['done' => true], $this->nomba->request('GET', '/v1/a'));
        $this->assertSame('https://api.nomba.com/v1/auth/token/refresh', $this->calls[2]['url']);
        $this->assertSame('Bearer at2', $this->calls[3]['headers']['Authorization']);
    }

    public function testARefreshFailingWith5xxIsNotRetriedAsAnIssue(): void
    {
        $this->queue = [self::ok(self::token(1, 1)), self::failed(500, '500', 'Server error')];
        $this->nomba->issueToken();
        $e = self::thrown(fn () => $this->nomba->request('GET', '/v1/a'));
        $this->assertSame(500, $e->status);
        $this->assertCount(2, $this->calls);
    }

    public function testUnknownEnvironmentThrows(): void
    {
        $this->expectExceptionMessage('Unknown environment');
        $this->client(['environment' => 'live']);
    }

    public function testA200WithANon00CodeThrowsTokenExceptionWrappingNombaException(): void
    {
        $this->queue = [[200, '{"code":"01","description":"Invalid credentials","data":null}']];
        $e = self::thrown(fn () => $this->nomba->issueToken());
        $this->assertInstanceOf(TokenException::class, $e);
        $inner = $e->getPrevious();
        $this->assertInstanceOf(NombaException::class, $inner);
        $this->assertSame([200, '01', 'Invalid credentials'], [$inner->status, $inner->nombaCode, $inner->description]);
    }

    public function testANonJsonErrorResponseThrowsWithTheHttpStatus(): void
    {
        // Node reports the HTTP status text ("Bad Gateway"); the curl transport has none, so it says "HTTP 502".
        $this->queue = [[502, '<html>bad gateway</html>']];
        $e = self::thrown(fn () => $this->nomba->issueToken());
        $this->assertInstanceOf(TokenException::class, $e);
        $inner = $e->getPrevious();
        $this->assertInstanceOf(NombaException::class, $inner);
        $this->assertSame([502, '502', 'HTTP 502'], [$inner->status, $inner->nombaCode, $inner->description]);
    }

    public function testUsesACustomTokenStoreForGetSetAndClear(): void
    {
        $store = new MemoryTokenStore();
        $this->queue = [self::ok(self::token(1)), [200, '{"code":"00","description":"revoked"}']];
        $nomba = $this->client(['tokenStore' => $store]);
        $nomba->issueToken();
        $this->assertSame('at1', $store->get()['access_token']);
        $nomba->revokeToken();
        $this->assertNull($store->get());
    }

    // Replaces Node's "instances sharing a store with a lock issue only one token": PHP has no concurrent
    // calls in one process, so what matters is that auth runs inside the lock and others reuse the token.
    public function testAuthRunsInsideTheLock(): void
    {
        $store = new MemoryTokenStore();
        $lock = new class ($store) implements TokenLock {
            public array $log = [];

            public function __construct(private MemoryTokenStore $store)
            {
            }

            public function synchronized(callable $fn): mixed
            {
                $this->log[] = 'lock';
                $result = $fn();
                $this->log[] = $this->store->get() ? 'unlock with token' : 'unlock';
                return $result;
            }
        };
        $this->queue = [self::ok(self::token(1)), self::ok([]), self::ok([])];
        $this->client(['tokenStore' => $store, 'tokenLock' => $lock])->request('GET', '/v1/a');
        $this->client(['tokenStore' => $store, 'tokenLock' => $lock])->request('GET', '/v1/b');
        $this->assertSame(['lock', 'unlock with token'], $lock->log);
        $this->assertCount(3, $this->calls); // the second client reused the first one's token
    }

    public function testTheDefaultFileStoreSharesTheTokenBetweenClients(): void
    {
        $opts = ['clientId' => 'cid-' . bin2hex(random_bytes(6)), 'tokenStore' => null];
        $this->queue = [self::ok(self::token(1)), self::ok([]), self::ok([]), self::ok([])];
        $this->client($opts)->request('GET', '/v1/a');
        $second = $this->client($opts);
        $second->request('GET', '/v1/b');
        $this->assertCount(3, $this->calls); // one issue, shared
        $second->revokeToken(); // also deletes the file
        $this->assertSame('/v1/auth/token/revoke', parse_url($this->calls[3]['url'], PHP_URL_PATH));
    }

    public function testA401AdoptsATokenAnotherInstanceAlreadyStored(): void
    {
        $store = new MemoryTokenStore();
        $this->queue = [
            self::ok(self::token(1)),
            function () use ($store) {
                $store->set(self::token(2)); // another instance rotated the session
                return self::failed(401, '401', 'Unauthorized');
            },
            self::ok(['done' => true]),
        ];
        $nomba = $this->client(['tokenStore' => $store]);
        $nomba->issueToken();
        $this->assertSame(['done' => true], $nomba->request('GET', '/v1/a'));
        $this->assertCount(3, $this->calls);
        $this->assertSame('Bearer at2', $this->calls[2]['headers']['Authorization']);
    }

    public function testAStoreThatKeepsFailingSetDoesNotFailRequestsOrForceAReissue(): void
    {
        $sets = 0;
        $errors = [];
        $store = self::store(set: function () use (&$sets) {
            $sets++;
            throw new \RuntimeException('redis down');
        });
        $this->queue = [self::ok(self::token(1)), self::ok([]), self::ok([])];
        $nomba = $this->client(['tokenStore' => $store, 'onStoreError' => function ($e) use (&$errors) {
            $errors[] = $e;
        }]);
        $nomba->request('GET', '/v1/a');
        $nomba->request('GET', '/v1/b');
        $this->assertSame(3, $sets); // first try + 2 retries
        $this->assertCount(1, $errors);
        $this->assertCount(3, $this->calls); // one issue, two requests
        $this->assertSame('Bearer at1', $this->calls[2]['headers']['Authorization']);
    }

    public function testATransientSetFailureIsRetriedWithoutReportingAnError(): void
    {
        $sets = 0;
        $errors = 0;
        $store = self::store(set: function () use (&$sets) {
            if (++$sets === 1) {
                throw new \RuntimeException('blip');
            }
        });
        $this->queue = [self::ok(self::token(1))];
        $this->client(['tokenStore' => $store, 'onStoreError' => function () use (&$errors) {
            $errors++;
        }])->issueToken();
        $this->assertSame(2, $sets);
        $this->assertSame(0, $errors);
    }

    public function testAFailingGetFallsBackToThisProcessesToken(): void
    {
        $inner = new MemoryTokenStore();
        $down = false;
        $errors = 0;
        $store = self::store(
            get: function () use ($inner, &$down) {
                if ($down) {
                    throw new \RuntimeException('redis down');
                }
                return $inner->get();
            },
            set: fn ($t) => $inner->set($t),
        );
        $this->queue = [self::ok(self::token(1)), self::ok([])];
        $nomba = $this->client(['tokenStore' => $store, 'onStoreError' => function () use (&$errors) {
            $errors++;
        }]);
        $nomba->issueToken();
        $down = true;
        $nomba->request('GET', '/v1/a');
        $this->assertGreaterThan(0, $errors);
        $this->assertCount(2, $this->calls); // no re-issue
    }

    public function testEveryRequestCarriesTheTimeout(): void
    {
        $this->queue = [self::ok(self::token(1))];
        $this->client(['timeoutMs' => 1234])->issueToken();
        $this->assertSame(1234, $this->calls[0]['timeoutMs']);
    }

    private static function store(?\Closure $get = null, ?\Closure $set = null): TokenStore
    {
        return new class ($get ?? fn () => null, $set ?? function () {
        }) implements TokenStore {
            public function __construct(private \Closure $get, private \Closure $set)
            {
            }

            public function get(): ?array
            {
                return ($this->get)();
            }

            public function set(array $token): void
            {
                ($this->set)($token);
            }

            public function clear(): void
            {
            }
        };
    }
}
