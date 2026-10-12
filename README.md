# Nomba PHP SDK

PHP client for [Nomba's](https://nomba.com) APIs. It is a port of `nomba-node-sdk`, with the same token handling, retry rules and idempotency keys. It has no runtime dependencies beyond `ext-curl` and `ext-json`.

## Requirements

- PHP 8.1+
- Nomba API credentials (`clientId`, `clientSecret`, `accountId`)

## Installation

```bash
composer require nomba/nomba-php-sdk
```

## Quick start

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

Resources: `accounts`, `virtualAccounts`, `checkout`, `charge`, `transfers`, `requery`, `directDebits`, `transactions`, `terminals`, `billElectricity`, `billCable`, `billBetting`, `billData`, `electricity`, `cable`, `betting`, `airtime`, `data`, `globalCollections`, `globalPayout`, `webhooks`. The `bill*` resources are v1 lookups only (providers, plans, customer-id validation); `electricity`, `cable`, `betting`, `airtime` and `data` are the v2 payment endpoints, each with a `*FromSubAccount` variant. Method names match the Node SDK.

Money-moving calls on `transfers`, `electricity`, `cable`, `betting`, `airtime` and `data` take an optional trailing `$options` array (`idempotencyKey`, `onSuccess`, `onPending`). A response whose body code means "still processing" (e.g. transfer code `201`, bill code `201`) is classified as pending: it throws `UnconfirmedOutcomeException` unless you pass `onPending`, instead of being returned as if it had succeeded. Where the Node SDK defaults the idempotency key to your reference (such as `merchantTxRef`), this SDK does too.

Options (named arguments): `tokenStore`, `onStoreError`, `timeoutMs` (30000), `maxAttempts` (3), `retryDelayMs` (500), `transport`.

## Token storage

Nomba allows one session per client, so every process that uses the same credentials must share one token.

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

## Errors

- `NombaException`: a definite rejection (`status`, `nombaCode`, `description`).
- `OutcomeUnknownException`: a mutating call timed out or failed mid-flight and **may have gone through**. Check its status (webhook or requery) before you retry, and reuse the same `idempotencyKey`.

## Webhooks

```php
$ok = Nomba\Webhook::verify(
    file_get_contents('php://input'),
    $_SERVER['HTTP_NOMBA_SIGNATURE'] ?? null,
    $_SERVER['HTTP_NOMBA_TIMESTAMP'] ?? '',
    $signingKey,
);
```

## Development

```bash
composer install && composer test
```

## Releasing

Releases are automated with [release-please](https://github.com/googleapis/release-please). Write commit messages (or squash-merge PR titles) as [Conventional Commits](https://www.conventionalcommits.org):

| Commit | Release |
|---|---|
| `fix: ...` | patch (1.0.0 → 1.0.1) |
| `feat: ...` | minor (1.0.0 → 1.1.0) |
| `feat!: ...` or a `BREAKING CHANGE:` footer | major (1.0.0 → 2.0.0) |
| `docs:`, `chore:`, `test:`, `refactor:` | no release on their own |

On each push to `main`, release-please keeps a release PR up to date. That PR carries the next version, the `CHANGELOG.md` entry and the `@version` in every source header. Merging it tags the release, and Packagist reads the version from the tag. Don't edit `CHANGELOG.md` or the `@version` tags by hand. When you add a source file, add it to `extra-files` in `release-please-config.json`; the test suite fails until you do.

