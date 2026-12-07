Verter API Client
=================

Client for Verter — the service that serves exchange rates (`/api/v1/rates`).

## Installation

```bash
composer require verter/client
```

Requires PHP 8.5. Services still on PHP 8.4 or older stay on `verter/client` 1.x.

## Usage

```php
use VerterClient\Client\RateClient;

$client = new RateClient(
    baseUrl: 'https://verter.info',
    apiKey: $verterApiKey,
    logger: $logger,             // optional, PSR-3
    httpClient: $httpClient,     // optional: your own Symfony HttpClient (scoped, traced, mocked in tests)
    timeout: 5.0,                // optional: seconds without data, connecting included (default 5)
    maxDuration: 15.0,           // optional: seconds for the whole request (default 15)
);

$rate = $client->getRate('KZT', 'USD', 'auto');              // now
$rate = $client->getRate('KZT', 'USD', 'auto', $dateTime);   // as of a date

$rate?->getRate(); // 1 KZT in USD
```

`getRate()` returns:

- a `RateItem` (rate, base, quote, source, channel, set/collected time, intermediate rates);
- `null` when Verter has no rate for the pair (HTTP 404 with Verter's own error body, or no `data`);
- throws `VerterTransportException` when Verter cannot be reached or fails (timeouts, 5xx, 401/403, a 404 that
  is not Verter's), and `VerterFormatException` when the answer is not JSON.

The date is sent as `Y-m-d H:i:s` without a time zone and Verter reads it as UTC: pass a UTC date
when the application runs in another zone.

## Development

```bash
composer check      # phpstan + phpunit
composer coverage   # coverage of src (100%)
```
