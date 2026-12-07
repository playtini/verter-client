# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Verter Client is a PHP library for querying exchange rates from the Verter API service. It uses Symfony HttpClient for HTTP and supports PSR-3 logging.

## Commands

```bash
# Install dependencies
composer install

# phpstan + phpunit (what CI runs)
composer check

# Run a single test
composer test -- tests/Client/Object/RateItemTest.php

# Coverage of src (must stay 100%; pcov, zend.assertions=1)
composer coverage

# Static analysis (src and tests, level max)
composer stan
```

## Architecture

- **`BaseClient`** — Abstract base class handling HTTP via Symfony HttpClient (an injected `HttpClientInterface`, or one created on first use), authentication (API key), timeouts (`timeout` 5 s idle, `maxDuration` 15 s), logging, and SSL config. All clients extend this. Consumers on 1.x override `sendRequest()` (hostpay/payment_gateway `TimeoutRateClient`): keep its signature.
- **`RateClient`** — Concrete client for the `/api/v1/rates` endpoint. Returns `RateItem`, or null when Verter has no rate (404 with Verter's `{"status":"error"}` body, or no `data`). Other failures become `VerterTransportException` / `VerterFormatException`.
- **`RateItem`** — Immutable value object (readonly promoted properties, private constructor). Created via `RateItem::createFromJson()`. Implements `JsonSerializable`. Supports recursive intermediate rates.
- **Exceptions** — `VerterTransportException` (HTTP/network errors) and `VerterFormatException` (JSON parsing errors), both extend `RuntimeException`.

## Key Conventions

- PHP 8.5+ with constructor property promotion and readonly properties (2.x; 1.x is PHP 8.4 for older services)
- PSR-4 autoloading: `VerterClient\` → `src/`, `VerterClient\Tests\` → `tests/`
- PHPStan at max level on `src` and `tests` — all code must pass `composer stan`
- Every behaviour change gets a test that fails on the old code, and a CHANGELOG entry
- 4-space indentation, LF line endings, UTF-8
