# Changelog

## 2.0.0 (unreleased)

### Changed (BC)
- PHP `^8.5` (1.x stays for services on PHP 8.4 and older), `symfony/http-client` `^8.1`.
- `getRate()` returns `null` for a pair Verter has no rate for. Verter answers it with HTTP 404 and its own
  error body (`{"status":"error","errors":"Rate for X/Y not found"}`); 1.x threw `VerterTransportException`, so
  callers logged every missing pair as a transport error. Any other 404 (wrong base URL, a proxy) still throws.
  Logged as `verterclient.rate_not_found`.
- Requests are time-boxed: 5 s without data (`timeout`), 15 s in total (`maxDuration`). 1.x had no limit but
  PHP's `default_socket_timeout` (60 s by default) — the reason services wrapped the client in their own
  Guzzle subclass with timeouts.

### Added
- Optional constructor arguments `httpClient` (any `Symfony\Contracts\HttpClient\HttpClientInterface`: the
  application's scoped or traced client, `MockHttpClient` in tests), `timeout` and `maxDuration`. Without a
  client one is created on first use and reused (1.x created a new one per request).
- CI on GitHub-hosted runners (public repository; PHP 8.5, phpstan on `src` and `tests`, phpunit with coverage), PR-title check,
  branch-tasks workflow.
