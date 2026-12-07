<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/banner-dark.svg">
  <img alt="Nomba PHP SDK" src=".github/assets/banner-light.svg" width="100%">
</picture>

# Nomba PHP SDK

PHP client for [Nomba's](https://developer.nomba.com) APIs: accounts, virtual accounts, checkout, card charges, transfers, transactions, terminals, direct debits, bills, airtime/data, global payouts and collections, and webhook verification. It is a port of `nomba-node-sdk`, with the same token handling, retry rules and idempotency keys.

[![CI](https://github.com/NombaOSS/nomba-php-sdk/actions/workflows/ci.yml/badge.svg)](https://github.com/NombaOSS/nomba-php-sdk/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Requires PHP 8.1 or later. No runtime dependencies beyond `ext-curl` and `ext-json`.

## Install

```bash
composer require nomba/nomba-php-sdk
```

## Quickstart

```php
use Nomba\Nomba;

$nomba = new Nomba(
    clientId: getenv('NOMBA_CLIENT_ID'),
    clientSecret: getenv('NOMBA_CLIENT_SECRET'),
    accountId: getenv('NOMBA_ACCOUNT_ID'),
    environment: 'sandbox', // 'production' (default) or 'sandbox'
);

$balance = $nomba->accounts->getParentBalance();

foreach ($nomba->accounts->iterateParentTerminals() as $terminal) {
    // every page, fetched lazily
}
```

No request is made until the first API call; the access token is obtained then.

## Configuration

Every option is a named constructor argument.

| Option | Default | Notes |
|---|---|---|
| `clientId` | — | Required. |
| `clientSecret` | — | Required. |
| `accountId` | — | Required. Your parent account ID, sent as the `accountId` header on every request. |
| `environment` | `'production'` | `'production'` or `'sandbox'`. Credentials and environment must match. |
| `tokenStore` | `FileTokenStore` in the system temp dir | A `Nomba\TokenStore`. See [Token store](#token-store). |
| `tokenLock` | the store, if it is also a `TokenLock` | A `Nomba\TokenLock`. Serializes auth across processes. |
| `onStoreError` | `error_log` | `callable(\Throwable): void`, called when the token store fails. Requests keep working from this process's in-memory copy. |
| `timeoutMs` | `30000` | Per-request timeout. |
| `maxAttempts` | `3` | Total tries for a GET request (or any request hitting 429). Mutating calls always make one attempt — see [Retries and idempotency](#retries-and-idempotency). |
| `retryDelayMs` | `500` | Delay before the first retry; it doubles each time. |
| `transport` | ext-curl | `fn(string $method, string $url, array $headers, ?string $body, int $timeoutMs): array{int, string}`. Swap in a mock, or anything else that can make an HTTP call. |

An unknown `environment` throws `\InvalidArgumentException` at construction.

## Responses

Nomba wraps every response in `{ code, description, data }`. The SDK checks the HTTP status and `code` (`"00"`, `"200"` and `"201"` are accepted depending on endpoint) and returns `data` only, as a PHP array.

A body `code` that means "still processing" (for example transfer or bill payment code `"201"`) is classified as **pending**, not success: it throws `UnconfirmedOutcomeException` unless you pass `onPending` in a mutating call's `$options`. This is separate from a definite rejection, which throws `NombaException` instead — see [Errors](#errors).

## Resources

Methods that work on the parent account or a sub-account have a `*FromSubAccount`/`ForSubAccount` variant, or take the sub-account id as an argument.

### Accounts

```php
$parent = $nomba->accounts->getParentAccount();
$balance = $nomba->accounts->getParentBalance();
$sub = $nomba->accounts->getSubAccount(['accountId' => $subAccountId]);
$subBalance = $nomba->accounts->getSubAccountBalance($subAccountId);
$page = $nomba->accounts->listParentTerminals(['limit' => 50]);
foreach ($nomba->accounts->iterateParentTerminals() as $terminal) { /* every page */ }
```

### Virtual accounts

```php
$account = $nomba->virtualAccounts->create(['accountRef' => 'customer-881', 'accountName' => 'Ada Obi', 'bvn' => '22222222222']);
$account = $nomba->virtualAccounts->get('customer-881');
$nomba->virtualAccounts->update('customer-881', ['accountName' => 'Ada Obi Ltd']);
$nomba->virtualAccounts->expire('customer-881');
$page = $nomba->virtualAccounts->list(['expired' => false], ['limit' => 50]);
foreach ($nomba->virtualAccounts->iterate(['expired' => false]) as $account) { /* ... */ }
```

### Checkout and card charges

```php
$order = $nomba->checkout->createOrder([
    'order' => ['orderReference' => 'order-1042', 'callbackUrl' => 'https://example.com/callback', 'customerEmail' => 'customer@example.com', 'amount' => 15000.00, 'currency' => 'NGN'],
    'tokenizeCard' => true,
]);
$tx = $nomba->checkout->fetchTransaction(['orderReference' => 'order-1042']);
$nomba->checkout->refund(['orderReference' => 'order-1042', 'amount' => 5000]);

// Saved (tokenized) cards
$charge = $nomba->checkout->chargeTokenizedCard(['tokenKey' => $tokenKey, 'order' => [/* as above */]]);
$cards = $nomba->checkout->listTokenizedCards(['customerEmail' => 'customer@example.com']);
$nomba->checkout->deleteTokenizedCard($tokenKey);
```

`charge` covers the lower-level, build-your-own-checkout card flow with OTP/3DS: `submitCardDetails`, `submitCardOtp`, `resendOtp`, `fetchTransactionDetails`, `fetchFlashAccount`, `cancelTransaction`, `requestSavedCardsOtp`, `getSavedCards`, `requestSaveCardOtp`, `submitSaveCardOtp`.

### Transfers

```php
$banks = $nomba->transfers->listBanks();
$recipient = $nomba->transfers->lookupBankAccount(['accountNumber' => '0123456789', 'bankCode' => '058']);

$transfer = $nomba->transfers->bankTransfer([
    'amount' => 2500.00,
    'accountNumber' => '0123456789',
    'accountName' => $recipient['accountName'],
    'bankCode' => '058',
    'narration' => 'Order 1042',
    // merchantTxRef is optional; the SDK generates one if you leave it out — see Retries and idempotency.
]);

$nomba->transfers->walletTransfer(['amount' => 1000, 'receiverAccountId' => $otherAccountId]);
```

### Transactions and requery

```php
$page = $nomba->transactions->listParentTransactions(['limit' => 50]);
$page = $nomba->transactions->filterParentTransactions(['status' => 'SUCCESS'], ['limit' => 50]);
$bank = $nomba->transactions->listBankTransactions(['limit' => 50]);

$tx = $nomba->requery->fetchParentTransaction(['merchantTxRef' => 'payout-1042']);
$tx = $nomba->requery->requeryBySession($sessionId);
```

### Terminals

```php
$nomba->terminals->assignToParent(['serialNumber' => 'SN123', 'terminalLabel' => 'Till 1']);
$nomba->terminals->unassignFromParent(['serialNumber' => 'SN123']);
$nomba->terminals->pushPaymentRequest('2KUD0001', ['amount' => 5000, 'currency' => 'NGN']);
```

### Direct debits

```php
$mandate = $nomba->directDebits->createMandate([
    'customerAccountNumber' => '0123456789', 'bankCode' => '058',
    'customerName' => 'Ada Obi', 'customerAccountName' => 'Ada Obi', 'customerEmail' => 'ada@example.com',
    'amount' => 10000, 'frequency' => 'MONTHLY', 'merchantReference' => 'sub-ada-1',
    'startDate' => '2026-02-01T00:00:00Z', 'endDate' => '2027-01-31T00:00:00Z',
]);
$status = $nomba->directDebits->getMandateStatus($mandate['mandateId']);
$nomba->directDebits->debitMandate(['mandateId' => $mandate['mandateId'], 'amount' => '10000']);
$nomba->directDebits->listMandates(['page' => 1, 'pageSize' => 20]);
$nomba->directDebits->updateMandateStatus(['mandateId' => $mandate['mandateId'], 'status' => 'SUSPEND']);
```

### Bills and airtime/data

`billElectricity`, `billCable`, `billBetting` and `billData` are v1 lookups (providers, plans, customer-id validation). `electricity`, `cable`, `betting`, `airtime` and `data` are the v2 purchase endpoints.

```php
$providers = $nomba->billElectricity->getElectricityProviders();
$nomba->billElectricity->lookupMeter(['disco' => 'IKEDC', 'customerId' => '45700000000']);
$nomba->electricity->payElectricity(['disco' => 'IKEDC', 'customerId' => '45700000000', 'amount' => 5000, 'meterType' => 'PREPAID', 'payerName' => 'Ada Obi']);

$plans = $nomba->billData->getDataPlans('mtn');
$nomba->data->buyData(['productId' => $plans[0]['productId'], 'phoneNumber' => '08030000000', 'network' => 'MTN']);
$nomba->airtime->buyAirtime(['amount' => 500, 'phoneNumber' => '08030000000', 'network' => 'MTN']);

$plans = $nomba->billCable->getCablePlans('DSTV');
$nomba->cable->subscribeCableTv(['cableTvType' => 'DSTV', 'customerId' => '7012345678', 'amount' => 9000, 'payerName' => 'Ada Obi']);

$providers = $nomba->billBetting->getBettingProviders();
$nomba->betting->payBetting(['bettingProvider' => $providers[0]['id'], 'customerId' => 'user-1', 'amount' => 1000, 'phoneNumber' => '08030000000', 'payerName' => 'Ada Obi']);
```

### Global payout and collections

```php
$accounts = $nomba->globalPayout->listAccounts();
$rates = $nomba->globalPayout->exchangeRates(['from' => 'NGN', 'to' => 'USD']);
$methods = $nomba->globalPayout->paymentMethods(['destinationCountryIsoCode' => 'GB']);
$quote = $nomba->globalPayout->convert(['amount' => 100000, 'currency' => 'NGN', 'destinationCurrency' => 'GBP']);
$payout = $nomba->globalPayout->authorizeTransfer([/* ... */], idempotencyKey: 'gp-1042');
$nomba->globalPayout->getTransaction($payout['wtTransactionId']);

$providers = $nomba->globalCollections->inflowProviders();
$inflow = $nomba->globalCollections->initiateInflow([/* ... */], idempotencyKey: 'in-1');
$nomba->globalCollections->getTransaction($inflow['transactionReference']);
```

Global payout and collection calls have no other reference field to default an idempotency key from, so they throw `IdempotencyKeyAbsentException` if you omit one — pass your own.

### Webhooks (management)

```php
$nomba->webhooks->eventLogs(['limit' => 50]);
$nomba->webhooks->repush($hookRequestId);
```

See [Webhooks](#webhooks) below for verifying an incoming webhook, which needs no API credentials.

## Errors

| Exception | When |
|---|---|
| `NombaException` | A definite rejection: a non-2xx response, or a 2xx whose body `code` is not one the call accepts. Carries `status`, `nombaCode`, `description`. |
| `UnconfirmedOutcomeException` | A readable response whose body `code` means "pending" (e.g. `"201"`), and no `onPending` handler was given. |
| `OutcomeUnknownException` | A mutating call timed out, hit a network error, a 5xx or a 409, so it **may have gone through**. Carries `method`, `path`, `idempotencyKey`, `attempts`. Check its status (webhook or requery) before retrying, reusing the same reference. |
| `TokenException` | Issuing or refreshing the access token failed; no API request for your call was sent. |
| `IdempotencyKeyAbsentException` | An endpoint with no other reference field (global payout/collections) was called without an `idempotencyKey`. |

```php
use Nomba\NombaException;
use Nomba\OutcomeUnknownException;

try {
    $nomba->transfers->bankTransfer($params);
} catch (OutcomeUnknownException $e) {
    // Requery with $e->idempotencyKey before deciding whether to retry.
} catch (NombaException $e) {
    error_log("{$e->status} {$e->nombaCode}: {$e->description}");
}
```

## Retries and idempotency

GET requests and token issue/refresh are retried automatically, up to `maxAttempts` times, on a timeout, network error, HTTP 429, 5xx or 409. Delay doubles each time from `retryDelayMs`, with ~20% jitter.

**A mutating call is never auto-retried**, except on 429 (never processed at all). A live sandbox check found `X-Idempotent-key` does not dedupe retried transfers or bill payments; the field that does is your own reference (`merchantTxRef`, `merchantReference`, etc.) in the request body. If a mutating call fails ambiguously, it throws `OutcomeUnknownException` instead of retrying: requery before you decide to resend, and if you do, reuse the same reference. The one exception is a 401: the SDK renews the token and replays the request once, since a 401 means Nomba rejected it before processing.

Transfers, v2 bill payments, airtime/data purchases and the terminal payment prompt default their idempotency key to your reference field, generating a UUID v4 for it if you leave it out:

```php
$result = $nomba->transfers->bankTransfer($params); // merchantTxRef omitted — one is generated
```

## Pagination

Cursor-paginated methods return one page as `['results' => [...], 'cursor' => '...']`; an empty or missing cursor means the last page. Each has a matching `iterate*` method that returns a `Generator`, fetching the next page only once consumed:

```php
foreach ($nomba->transactions->iterateParentTransactions(['limit' => 50]) as $tx) {
    echo $tx['id'], ' ', $tx['status'], PHP_EOL;
}
```

## Webhooks

```php
use Nomba\Webhook;

$ok = Webhook::verify(
    file_get_contents('php://input'),
    $_SERVER['HTTP_NOMBA_SIGNATURE'] ?? null,
    $_SERVER['HTTP_NOMBA_TIMESTAMP'] ?? '',
    $signingKey,
);
```

`Webhook::verify()` needs no API credentials and never throws — it returns `false` for a missing or malformed signature or body. `$nomba->webhooks->verify()` is not the same thing: that's the management API for replaying delivery logs.

## Token store

Nomba allows one session per client, so every process sharing credentials must share one token.

**One server (the default).** Tokens are kept in a `FileTokenStore` in the system temp directory, and processes take turns using `flock`, so all PHP-FPM workers share one token. The file is written with mode 0600, and a symlink or a file owned by another user is refused. To keep the file somewhere private, pass your own path:

```php
new Nomba(..., tokenStore: new Nomba\FileTokenStore('/var/lib/myapp/nomba-token.json'));
```

**Several servers.** Share the token and the lock through Redis or similar. Built-in adapters exist for PSR-16 caches and `symfony/lock`:

```php
use Nomba\{Psr16TokenStore, SymfonyTokenLock};
use Symfony\Component\Lock\{LockFactory, Store\RedisStore};

new Nomba(
    ...,
    tokenStore: new Psr16TokenStore($psr16Cache),   // e.g. Laravel's Cache::store('redis')
    tokenLock: new SymfonyTokenLock(new LockFactory(new RedisStore($redis))),
);
```

You can also implement `Nomba\TokenStore` (`get`, `set`, `clear`) and `Nomba\TokenLock` (`synchronized`) directly. The lock must expire if the process holding it dies. Store errors never fail a request: the SDK falls back to its in-process copy of the token and reports the error through `onStoreError`.

## Sandbox and production

The client defaults to `'production'`; pass `'environment' => 'sandbox'` to use `https://sandbox.nomba.com` instead. Sandbox and production have separate credentials, from your Nomba dashboard.

Never commit API keys, client secrets, account IDs or a `.env` file. Tests that call Nomba must use **sandbox** credentials. CI never has access to Nomba credentials.

## Development

```bash
composer install
composer test       # PHPUnit, fake transport only — no network call
composer analyse    # PHPStan, level 8
composer coverage    # PHPUnit with a Clover report; CI gates at 90% line coverage
```

## Releasing

Releases are automated. PRs are squash-merged, so write each PR title as a [Conventional Commit](https://www.conventionalcommits.org); the `pr-title` check enforces this.

| PR title | Release |
|---|---|
| `fix: ...`, `perf: ...`, `revert: ...` | patch (1.0.0 → 1.0.1) |
| `feat: ...` | minor (1.0.0 → 1.1.0) |
| `feat!: ...` (any type with `!`) | major (1.0.0 → 2.0.0) |
| `docs:`, `chore:`, `test:`, `refactor:`, `ci:`, `build:`, `style:` | no release on their own |

On each push to `main`, the `release` workflow runs CI and works out the next version from the PR titles since the last `vX.Y.Z` tag. If there is one, it waits for a maintainer to approve the `release` environment in the Actions run, then creates the tag and GitHub Release. Packagist reads the version from the tag. Nothing is committed back to `main`, and `composer.json` has no `version` field.

## Links

- API docs: https://developer.nomba.com
- Documented API/SDK discrepancies: [CORRECTIONS.md](CORRECTIONS.md)
- Changes: [GitHub Releases](https://github.com/NombaOSS/nomba-php-sdk/releases)

## Contributing

See the [NombaOSS contributing guide](https://github.com/NombaOSS/.github/blob/main/CONTRIBUTING.md) and [security policy](https://github.com/NombaOSS/.github/blob/main/SECURITY.md). Pull requests need a passing CI run and a review from [@NombaOSS/maintainers](CODEOWNERS).

## License

MIT. See [LICENSE](LICENSE).
