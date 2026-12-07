<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 Nomba
 *
 * This source file is subject to the MIT license that is bundled with this
 * source code in the LICENSE file.
 *
 * @package Nomba\SDK
 * @author Nomba <support@nomba.com>
 * @license MIT
 * @link https://developer.nomba.com
 * @since 1.0.0
 * @category Nomba
 * @copyright 2026 Nomba
 */

namespace Nomba;

use Composer\InstalledVersions;
use Nomba\Accounts\V1\Accounts;
use Nomba\VirtualAccounts\V1\VirtualAccounts;
use Nomba\Checkout\V1\Checkout;
use Nomba\Charge\V1\Charge;
use Nomba\Transfers\V2\Transfers;
use Nomba\Requery\V1\Requery;
use Nomba\DirectDebits\V1\DirectDebits;
use Nomba\Transactions\V1\Transactions;
use Nomba\Terminals\V1\Terminals;
use Nomba\Bills\V1\BillElectricity;
use Nomba\Bills\V1\BillCable;
use Nomba\Bills\V1\BillBetting;
use Nomba\AirtimeData\V1\BillData;
use Nomba\Bills\V2\Electricity;
use Nomba\Bills\V2\Cable;
use Nomba\Bills\V2\Betting;
use Nomba\AirtimeData\V2\Airtime;
use Nomba\AirtimeData\V2\Data;
use Nomba\GlobalCollections\V1\GlobalCollections;
use Nomba\GlobalPayout\V1\GlobalPayout;
use Nomba\Webhooks\V1\Webhooks;

/**
 * Nomba API client. Mirrors nomba-node-sdk's Nomba class.
 *
 * @phpstan-type TokenData array{businessId: string, access_token: string, refresh_token: string, expiresAt: string}
 */
final class Nomba
{
    private const BASE_URLS = [
        'production' => 'https://api.nomba.com',
        'sandbox' => 'https://sandbox.nomba.com',
    ];

    private const PACKAGE = 'nomba/nomba-php-sdk';

    // Docs: refresh the access_token at least 5 minutes before it expires.
    private const REFRESH_MARGIN_S = 300;
    // A failed store->set() is retried this many times (100ms, 200ms apart) before giving up on the shared copy.
    private const SET_RETRIES = 2;

    public readonly Accounts $accounts;
    public readonly VirtualAccounts $virtualAccounts;
    public readonly Checkout $checkout;
    public readonly Charge $charge;
    public readonly Transfers $transfers;
    public readonly Requery $requery;
    public readonly DirectDebits $directDebits;
    public readonly Transactions $transactions;
    public readonly Terminals $terminals;
    public readonly BillElectricity $billElectricity;
    public readonly BillCable $billCable;
    public readonly BillBetting $billBetting;
    public readonly BillData $billData;
    public readonly Electricity $electricity;
    public readonly Cable $cable;
    public readonly Betting $betting;
    public readonly Airtime $airtime;
    public readonly Data $data;
    public readonly GlobalCollections $globalCollections;
    public readonly GlobalPayout $globalPayout;
    public readonly Webhooks $webhooks;
    public readonly string $environment;

    private readonly string $baseUrl;
    private readonly TokenStore $store;
    private readonly ?TokenLock $lock;
    private readonly \Closure $onStoreError;
    private readonly \Closure $transport;
    // This process's copy of the latest token, used when the shared store is failing.
    /** @var TokenData|null */
    private ?array $local = null;
    // True when the last store->set() failed, so $local is newer than whatever the store holds.
    private bool $unsynced = false;

    /**
     * @param string $accountId The parent accountId of the business.
     * @param string $environment "production" (default) or "sandbox". Credentials and environment must match.
     * @param TokenStore|null $tokenStore Where the token is kept. Defaults to a FileTokenStore in the system temp dir,
     *                                   shared by every process on this server.
     * @param TokenLock|null $tokenLock Serializes auth across processes. Defaults to the store, if it is also a TokenLock.
     * @param callable|null $onStoreError Called when the token store fails; requests keep working from this process's copy. Defaults to error_log.
     * @param int $timeoutMs Per-request timeout.
     * @param int $maxAttempts Total tries per GET request (or any request hitting 429). Mutating calls always make one attempt.
     * @param int $retryDelayMs Delay before the first retry; it doubles each time.
     * @param callable|null $transport fn(string $method, string $url, array $headers, ?string $body, int $timeoutMs): array{int, string}
     *                                 (status, raw body). Throws on network failure. Defaults to ext-curl.
     * @throws \InvalidArgumentException $environment is neither "production" nor "sandbox".
     */
    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $accountId,
        string $environment = 'production',
        ?TokenStore $tokenStore = null,
        ?TokenLock $tokenLock = null,
        ?callable $onStoreError = null,
        private readonly int $timeoutMs = 30_000,
        private readonly int $maxAttempts = 3,
        private readonly int $retryDelayMs = 500,
        ?callable $transport = null,
    ) {
        if (!isset(self::BASE_URLS[$environment])) {
            throw new \InvalidArgumentException("Unknown environment \"$environment\"; use \"production\" or \"sandbox\"");
        }
        $this->environment = $environment;
        $this->baseUrl = self::BASE_URLS[$environment];
        // One file per client and environment, since each has its own session.
        $this->store = $tokenStore ?? new FileTokenStore(
            sys_get_temp_dir() . '/nomba-token-' . substr(hash('sha256', "$environment|$clientId"), 0, 16) . '.json',
        );
        $this->lock = $tokenLock ?? ($this->store instanceof TokenLock ? $this->store : null);
        $this->onStoreError = \Closure::fromCallable($onStoreError ?? static fn (\Throwable $e) => error_log((string) $e));
        $this->transport = \Closure::fromCallable($transport ?? self::curl(...));
        $this->accounts = new Accounts($this);
        $this->virtualAccounts = new VirtualAccounts($this);
        $this->checkout = new Checkout($this);
        $this->charge = new Charge($this);
        $this->transfers = new Transfers($this);
        $this->requery = new Requery($this);
        $this->directDebits = new DirectDebits($this);
        $this->transactions = new Transactions($this);
        $this->terminals = new Terminals($this);
        $this->billElectricity = new BillElectricity($this);
        $this->billCable = new BillCable($this);
        $this->billBetting = new BillBetting($this);
        $this->billData = new BillData($this);
        $this->electricity = new Electricity($this);
        $this->cable = new Cable($this);
        $this->betting = new Betting($this);
        $this->airtime = new Airtime($this);
        $this->data = new Data($this);
        $this->globalCollections = new GlobalCollections($this);
        $this->globalPayout = new GlobalPayout($this);
        $this->webhooks = new Webhooks($this);
    }

    /**
     * POST /v1/auth/token/issue. Rarely needs calling directly: request() issues a token automatically on
     * first use, and refreshes or re-issues it as needed.
     *
     * @return array the issued token (businessId, access_token, refresh_token, expiresAt)
     * @throws TokenException the credentials were rejected, or the issue request otherwise failed. No API request was sent.
     */
    public function issueToken(): array
    {
        return $this->locked(fn () => $this->issue());
    }

    /**
     * POST /v1/auth/token/refresh. Rarely needs calling directly: request() refreshes automatically within
     * 5 minutes of expiry.
     *
     * @return array the refreshed token (businessId, access_token, refresh_token, expiresAt)
     * @throws \LogicException no token is currently held; call issueToken() first.
     * @throws TokenException the refresh was rejected or otherwise failed. No API request was sent.
     */
    public function refreshToken(): array
    {
        return $this->locked(function () {
            $t = $this->read() ?? throw new \LogicException('No token to refresh; call issueToken() first');
            return $this->refresh($t);
        });
    }

    /**
     * POST /v1/auth/token/revoke. No-op if no token is held. A failure to clear the local token store is
     * reported through onStoreError rather than thrown; the token is still revoked server-side.
     *
     * @throws NombaException the revoke request failed.
     */
    public function revokeToken(): void
    {
        $this->locked(function () {
            $t = $this->read();
            if ($t === null) {
                return;
            }
            $this->send('POST', '/v1/auth/token/revoke', body: [
                'clientId' => $this->clientId,
                'access_token' => $t['access_token'],
            ]);
            $this->local = null;
            $this->unsynced = false;
            try {
                $this->store->clear();
            } catch (\Throwable $e) {
                ($this->onStoreError)($e);
            }
        });
    }

    /**
     * Authenticated call. Issues or refreshes the token as needed; returns the response `data`. An escape
     * hatch for an endpoint this SDK does not yet wrap a resource method around; prefer the resource methods
     * ($nomba->accounts, ->transfers, etc.) where one exists.
     *
     * @param string $method an HTTP method, e.g. "GET" or "POST"
     * @param string $path the request path, starting with "/", e.g. "/v1/accounts/parent"
     * @param array<string, string|int|float|bool|null> $query appended as a query string; null values are dropped
     * @param mixed $body JSON-encoded as the request body; null sends no body
     * @param list<string> $okCodes body `code` values that are not errors (default ["00"])
     * @param string|int|null $idempotencyKey sent as X-Idempotent-key on non-GET calls; a UUID is generated if omitted
     * @param string $codeField the response field read as the body code (default "code")
     * @param string $descriptionField the response field read as the error description (default "description")
     * @param list<string> $pendingCodes codes within $okCodes that mean "pending" rather than "success"; see Outcome::settle
     * @param callable|null $onSuccess runs on success instead of just returning the data
     * @param callable|null $onPending runs on a pending code instead of throwing UnconfirmedOutcomeException
     * @return mixed the response `data`, or whatever $onSuccess/$onPending returns
     * @throws NombaException a non-2xx response, or a 2xx whose body code is not in $okCodes.
     * @throws OutcomeUnknownException a timeout, network error, 5xx or 409 left a mutating call's outcome unknown.
     * @throws UnconfirmedOutcomeException the response's code is in $pendingCodes and no $onPending was given.
     * @throws TokenException issuing or refreshing the access token failed; no request for $path was sent.
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        mixed $body = null,
        array $okCodes = ['00'],
        string|int|null $idempotencyKey = null,
        string $codeField = 'code',
        string $descriptionField = 'description',
        array $pendingCodes = [],
        ?callable $onSuccess = null,
        ?callable $onPending = null,
    ): mixed {
        // Resources default the key to a caller's reference, which may be numeric (e.g. merchantReference).
        $idempotencyKey = $idempotencyKey === null ? null : (string) $idempotencyKey;
        $query = array_map(
            static fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : (string) $v,
            array_filter($query, static fn ($v) => $v !== null),
        );
        $url = $query ? $path . '?' . http_build_query($query) : $path;
        // One key for every attempt of this call, including the retry after a 401 token renewal.
        $key = $method === 'GET' ? null : ($idempotencyKey ?: Util::uuid());
        if ($key !== null) {
            Util::assertKey($key);
        }
        $args = compact('body', 'okCodes', 'codeField', 'descriptionField', 'pendingCodes', 'onSuccess', 'onPending')
            + ['idempotencyKey' => $key];
        $token = $this->accessToken();
        try {
            return $this->send($method, $url, ...['bearer' => $token] + $args);
        } catch (NombaException $e) {
            // Docs: a 401 signals the access_token expired; renew it and retry once.
            if ($e->status !== 401) {
                throw $e;
            }
            return $this->send($method, $url, ...['bearer' => $this->accessToken($token)] + $args);
        }
    }

    // Every issue, refresh and revoke runs under the lock, so only one process authenticates at a time.
    private function locked(callable $fn): mixed
    {
        return $this->lock ? $this->lock->synchronized($fn) : $fn();
    }

    /** @return TokenData */
    private function issue(): array
    {
        try {
            return $this->save($this->send('POST', '/v1/auth/token/issue', body: [
                'grant_type' => 'client_credentials',
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ]));
        } catch (\Throwable $e) {
            throw new TokenException('issue', $e);
        }
    }

    /**
     * @param TokenData $t
     * @return TokenData
     */
    private function refresh(array $t): array
    {
        try {
            return $this->save($this->send(
                'POST',
                '/v1/auth/token/refresh',
                body: ['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token']],
                bearer: $t['access_token'],
            ));
        } catch (NombaException $e) {
            // accessToken() inspects the status to decide whether to fall back to a re-issue; let it through as-is.
            throw $e;
        } catch (\Throwable $e) {
            throw new TokenException('refresh', $e);
        }
    }

    /**
     * @param TokenData $token
     * @return TokenData
     */
    private function save(array $token): array
    {
        // Nomba has already rotated the session, so this token must not be lost even if the store fails.
        $this->local = $token;
        for ($attempt = 0; ; $attempt++) {
            try {
                $this->store->set($token);
                $this->unsynced = false;
                return $token;
            } catch (\Throwable $e) {
                if ($attempt === self::SET_RETRIES) {
                    $this->unsynced = true;
                    ($this->onStoreError)($e);
                    return $token;
                }
                usleep(100_000 * ($attempt + 1));
            }
        }
    }

    /**
     * The shared store's token, or this process's newer copy when the store is failing or behind.
     *
     * @return TokenData|null
     */
    private function read(): ?array
    {
        try {
            $stored = $this->store->get();
        } catch (\Throwable $e) {
            ($this->onStoreError)($e);
            return $this->local;
        }
        $local = $this->local;
        // The store is authoritative unless our last write to it failed.
        if ($local === null || !$this->unsynced) {
            return $stored;
        }
        return $stored === null || strtotime($local['expiresAt']) > strtotime($stored['expiresAt']) ? $local : $stored;
    }

    /** @param TokenData|null $t */
    private function usable(?array $t, ?string $rejected): bool
    {
        return $t !== null
            && $t['access_token'] !== $rejected
            && strtotime($t['expiresAt']) - time() > self::REFRESH_MARGIN_S;
    }

    /** A stored token that is not `rejected` and is not within 5 minutes of expiry, else renew. */
    private function accessToken(?string $rejected = null): string
    {
        $cached = $this->read();
        if ($this->usable($cached, $rejected) && $cached !== null) {
            return $cached['access_token'];
        }
        $renewed = $this->locked(function () use ($rejected) {
            // Another instance may have renewed while we waited for the lock.
            $current = $this->read();
            if ($this->usable($current, $rejected) && $current !== null) {
                return $current;
            }
            if ($current === null) {
                return $this->issue();
            }
            try {
                return $this->refresh($current);
            } catch (NombaException $e) {
                // Only a rejected refresh_token warrants a full re-issue; not network, 429 or 5xx errors.
                if (in_array($e->status, [400, 401, 403], true)) {
                    return $this->issue();
                }
                throw $e;
            }
        });
        return $renewed['access_token'];
    }

    /**
     * One logical request, retried where that is verified safe:
     * - 429: never processed, so always retried, on GETs and mutating calls alike.
     * - GET: also retried on a timeout, network error, 5xx or 409, since reading data twice is harmless.
     * - A mutating call (has an idempotencyKey): NOT auto-retried on a timeout, network error, 5xx or 409.
     *   A live sandbox check (2026-09-22) showed X-Idempotent-key does not dedupe duplicate transfers or
     *   checkout orders. Such a call fails after one attempt with OutcomeUnknownException.
     * - Any other 4xx, or a non-ok body code: a definite rejection, thrown as is, no retry.
     *
     * @param list<string> $okCodes
     * @param list<string> $pendingCodes
     */
    private function send(
        string $method,
        string $path,
        mixed $body = null,
        ?string $bearer = null,
        array $okCodes = ['00'],
        ?string $idempotencyKey = null,
        string $codeField = 'code',
        string $descriptionField = 'description',
        array $pendingCodes = [],
        ?callable $onSuccess = null,
        ?callable $onPending = null,
    ): mixed {
        // An empty PHP array is sent as {}, since every body here is an object.
        $payload = match (true) {
            $body === null => null,
            $body === [] => '{}',
            default => json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        };
        $headers = ['accountId' => $this->accountId, 'X-Nomba-Php-Sdk-Version' => self::sdkVersion()];
        if ($payload !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        if ($bearer) {
            $headers['Authorization'] = "Bearer $bearer";
        }
        if ($idempotencyKey) {
            $headers['X-Idempotent-key'] = $idempotencyKey;
        }
        for ($attempt = 1; ; $attempt++) {
            try {
                [$status, $raw] = ($this->transport)($method, $this->baseUrl . $path, $headers, $payload, $this->timeoutMs);
                $ok = $status >= 200 && $status < 300;
                $json = json_decode($raw, true);
                if (!is_array($json)) {
                    // A 2xx we could not read (cut off, not JSON): whether it took effect is unknown.
                    if ($ok) {
                        throw new \RuntimeException("Unreadable response (HTTP $status)");
                    }
                    $json = null;
                }
                // Docs: a 200 does not always mean success; the body's code field must be "00" (or one the caller accepts).
                $code = $json[$codeField] ?? null;
                if (!$ok || !is_string($code) || !in_array($code, $okCodes, true)) {
                    $description = $json[$descriptionField] ?? null;
                    throw new NombaException(
                        $status,
                        is_string($code) ? $code : (string) $status,
                        is_string($description) ? $description : "HTTP $status",
                    );
                }
                $data = $json['data'] ?? null;
                if ($pendingCodes === []) {
                    return $data;
                }
                return Outcome::settle($method, $path, $code, $data, $pendingCodes, $onSuccess, $onPending, $idempotencyKey);
            } catch (UnconfirmedOutcomeException $e) {
                // A final, readable answer was classified as pending: not a transport failure, don't retry it.
                throw $e;
            } catch (\Exception $e) {
                $status = $e instanceof NombaException ? $e->status : null;
                // 409 is "same key still being processed" (retry) or a real key conflict (definite): only the message tells them apart.
                $inFlight = $status === 409 && preg_match('/being processed|retry/i', $e->description);
                if ($status !== null && $status < 500 && $status !== 408 && $status !== 429 && !$inFlight) {
                    throw $e;
                }
                // Verified unsafe to retry a mutating call on anything but 429 (see this method's doc comment).
                $safeToRepeat = $status === 429 || $method === 'GET';
                if ($attempt < $this->maxAttempts && $safeToRepeat) {
                    $delay = $this->retryDelayMs * 2 ** ($attempt - 1);
                    usleep((int) (($delay + mt_rand() / mt_getrandmax() * $delay * 0.2) * 1000));
                    continue;
                }
                if ($status === 429 || !$idempotencyKey) {
                    throw $e;
                }
                throw new OutcomeUnknownException($method, $path, $idempotencyKey, $attempt, $e);
            }
        }
    }

    /**
     * The default transport. ponytail: untested — every test injects a fake `transport` callable instead
     * (see tests/TestCase.php), by design, so the suite never makes a real network call; exercising this
     * directly would need live network I/O.
     *
     * @param non-empty-string $method
     * @return array{int, string}
     */
    private static function curl(string $method, string $url, array $headers, ?string $body, int $timeoutMs): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_HTTPHEADER => array_map(static fn ($k, $v) => "$k: $v", array_keys($headers), $headers),
        ] + ($body === null ? [] : [CURLOPT_POSTFIELDS => $body]));
        // CURLOPT_RETURNTRANSFER => true means curl_exec() returns the body as a string, or false on failure;
        // it never returns true, but the stub's return type is the same string|bool for every option set.
        $raw = curl_exec($ch);
        if (!is_string($raw)) {
            throw new \RuntimeException('Network error: ' . curl_error($ch));
        }
        return [curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $raw];
    }

    private static function sdkVersion(): string
    {
        if (!class_exists(InstalledVersions::class) || !InstalledVersions::isInstalled(self::PACKAGE)) {
            return 'unknown';
        }
        return ltrim(InstalledVersions::getPrettyVersion(self::PACKAGE) ?? 'unknown', 'v');
    }
}
