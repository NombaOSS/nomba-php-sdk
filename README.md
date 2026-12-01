# Nomba PHP SDK

Repository for work on the [Nomba](https://nomba.com) PHP SDK, a PHP client for Nomba's payments and banking APIs.

> [!NOTE]
> This repository is being set up and doesn't contain the SDK yet. The PHP package available today is [`nombaoss/nomba-php`](https://packagist.org/packages/nombaoss/nomba-php) on Packagist. Which repository becomes the home of the official PHP SDK is still being decided; until then, use the Packagist package and don't treat this repository as the official SDK.

## Layout

When the SDK lands here it will be a Composer package at the repository root, with a `composer.json`. CI validates it with `composer validate --strict`, installs it on PHP 8.1 to 8.5, runs `composer audit`, and runs its `cs-check`, `analyse` and `test` scripts if it defines them.

## Credentials

Never commit API keys, client secrets, account IDs or a `.env` file. Tests that call Nomba must use **sandbox** credentials from the Nomba dashboard. CI never has access to Nomba credentials.

## Contributing

See the [NombaOSS contributing guide](https://github.com/NombaOSS/.github/blob/main/CONTRIBUTING.md) and [security policy](https://github.com/NombaOSS/.github/blob/main/SECURITY.md). Pull requests need a passing CI run and a review from [@NombaOSS/maintainers](CODEOWNERS).

## License

[MIT](LICENSE)

