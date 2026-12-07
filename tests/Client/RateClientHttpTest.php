<?php

declare(strict_types=1);

namespace VerterClient\Tests\Client;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use VerterClient\Client\BaseClient;
use VerterClient\Client\Exception\VerterTransportException;
use VerterClient\Client\RateClient;

/** RateClient against a mocked Verter: the request it sends and how it reads the answers. */
class RateClientHttpTest extends TestCase
{
    private const string RATE = '{"data":{"set_at":"2026-12-07 00:00:00","collected_at":"2026-12-07 06:00:00","channel":"auto","source":"nbkz","base":"KZT","quote":"USD","rate":0.002}}';

    /** @var list<array{level: string, message: string, context: array<mixed>}> what the client logged */
    private array $logged = [];

    public function testPostsTheRateRequestWithTheKeyAndLogsIt(): void
    {
        $sent = [];
        $client = $this->client(new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            /** @var list<string> $headers */
            $headers = $options['headers'];
            $sent = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $options['body']];

            return new MockResponse(self::RATE);
        }));

        $rate = $client->getRate('KZT', 'USD', 'auto', new \DateTimeImmutable('2026-12-07 10:00:00'));

        self::assertSame(0.002, $rate?->getRate());
        self::assertSame('POST', $sent['method']);
        self::assertSame('https://verter.test/api/v1/rates', $sent['url']);
        self::assertIsArray($sent['headers']);
        self::assertContains('X-Api-Key: key', $sent['headers']);
        self::assertContains('Accept: application/json', $sent['headers']);
        self::assertSame('base=KZT&quote=USD&channel=auto&date=2026-12-07+10%3A00%3A00', $sent['body']);
        self::assertSame('verterclient.request', $this->logged[0]['message']);
        self::assertSame('https://verter.test/api/v1/rates', $this->logged[0]['context']['api_url']);
        self::assertSame(200, $this->logged[0]['context']['status_code']);
        self::assertSame('KZT', $this->logged[0]['context']['base']);
    }

    /**
     * Verter used to be called with no limit but PHP's default_socket_timeout (60 s by default), which is why
     * services wrapped the client in their own Guzzle subclass with timeouts.
     */
    public function testRequestsAreTimeBoxed(): void
    {
        $options = [];
        $client = $this->client(new MockHttpClient(static function (string $method, string $url, array $sent) use (&$options): MockResponse {
            $options = $sent;

            return new MockResponse(self::RATE);
        }));

        $client->getRate('KZT', 'USD', 'auto');

        self::assertSame(5.0, $options['timeout']);
        self::assertSame(15.0, $options['max_duration']);
    }

    public function testTimeoutsAndSslCanBeTuned(): void
    {
        $options = [];
        $client = new RateClient('https://verter.test', 'key', true, httpClient: new MockHttpClient(static function (string $method, string $url, array $sent) use (&$options): MockResponse {
            $options = $sent;

            return new MockResponse(self::RATE);
        }), timeout: 2.0, maxDuration: 3.0);

        $client->getRate('KZT', 'USD', 'auto');

        self::assertSame([2.0, 3.0, false, false], [$options['timeout'], $options['max_duration'], $options['verify_peer'], $options['verify_host']]);
    }

    /**
     * Verter answers an unknown pair with HTTP 404 and {"status":"error",...}: that is "no rate", the documented
     * null. The client used to throw VerterTransportException for it, so callers logged every missing pair
     * as a transport error.
     */
    public function testRateNotFoundIsNull(): void
    {
        $client = $this->client(new MockHttpClient(new MockResponse('{"status":"error","errors":"Rate for KZT/XXX not found"}', ['http_code' => 404])));

        self::assertNull($client->getRate('KZT', 'XXX', 'auto'));
        self::assertSame('verterclient.rate_not_found', $this->logged[0]['message']);
        self::assertSame('Rate for KZT/XXX not found', $this->logged[0]['context']['errors']);
    }

    /** An injected client may not buffer: the 404 body must still be readable after the HTTP exception read it. */
    public function testRateNotFoundIsNullWithAnUnbufferedClient(): void
    {
        $http = new MockHttpClient(new MockResponse('{"status":"error","errors":"Rate for KZT/XXX not found"}', [
            'http_code' => 404,
            'response_headers' => ['content-type' => 'application/json'],
        ]))->withOptions(['buffer' => false]);

        self::assertNull($this->client($http)->getRate('KZT', 'XXX', 'auto'));
    }

    /** Reading a 404 body can time out: that is still a logged VerterTransportException, not a bare TimeoutException. */
    public function testA404WhoseBodyTimesOutIsATransportError(): void
    {
        $http = new MockHttpClient(new MockResponse((static function (): \Generator {
            yield ''; // an empty chunk is a timeout for MockResponse
        })(), ['http_code' => 404]));
        $client = new RateClient('https://verter.test', 'key', logger: $this->logger(), httpClient: $http, timeout: 0.01);

        try {
            $client->getRate('KZT', 'XXX', 'auto');
            self::fail('VerterTransportException expected');
        } catch (VerterTransportException $e) {
            self::assertStringContainsString('404', $e->getMessage());
            self::assertSame('verterclient.error.client', $this->logged[0]['message']);
        }
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function dataTransportFailures(): iterable
    {
        yield 'a 404 that is not Verter (wrong base URL)' => [new MockResponse('<html lang="en">Not Found</html>', ['http_code' => 404])];
        yield 'a 404 with other JSON' => [new MockResponse('{"message":"no route"}', ['http_code' => 404])];
        yield 'a server error' => [new MockResponse('{"status":"error","errors":"boom"}', ['http_code' => 500])];
        yield 'denied' => [new MockResponse('{"status":"error","errors":"denied"}', ['http_code' => 403])];
    }

    #[DataProvider('dataTransportFailures')]
    public function testOtherFailuresStayTransportErrors(MockResponse $response): void
    {
        $this->expectException(VerterTransportException::class);

        $this->client(new MockHttpClient($response))->getRate('KZT', 'USD', 'auto');
    }

    public function testWithoutAClientARealOneIsCreatedOnce(): void
    {
        $client = new RateClient('https://verter.test', 'key');
        $httpClient = new \ReflectionMethod(BaseClient::class, 'httpClient');

        $first = $httpClient->invoke($client);

        self::assertSame($first, $httpClient->invoke($client));
        self::assertSame($first, new \ReflectionProperty(BaseClient::class, 'httpClient')->getValue($client));
    }

    private function client(MockHttpClient $http): RateClient
    {
        return new RateClient('https://verter.test', 'key', logger: $this->logger(), httpClient: $http);
    }

    private function logger(): AbstractLogger
    {
        return new class (function (string $level, string $message, array $context): void {
            $this->logged[] = ['level' => $level, 'message' => $message, 'context' => $context];
        }) extends AbstractLogger {
            public function __construct(private readonly \Closure $record)
            {
            }

            public function log($level, string|Stringable $message, array $context = []): void
            {
                ($this->record)(is_string($level) ? $level : 'unknown', (string) $message, $context);
            }
        };
    }
}
