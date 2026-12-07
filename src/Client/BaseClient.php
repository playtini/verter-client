<?php

namespace VerterClient\Client;

use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

abstract class BaseClient
{
    /** Seconds without any data (connecting included) before a request is given up. */
    public const float TIMEOUT = 5.0;

    /** Seconds a whole request may take. */
    public const float MAX_DURATION = 15.0;

    private string $logLevel = LogLevel::DEBUG;

    /**
     * @param HttpClientInterface|null $httpClient e.g. the application's own (scoped, traced) client;
     *                                             without one a plain HttpClient is created on first use
     */
    public function __construct(
        private readonly string $baseUrl = 'https://verter.info',
        private readonly string $apiKey = '',
        private readonly bool $ignoreSslErrors = false,
        private readonly LoggerInterface $logger = new NullLogger(),
        private ?HttpClientInterface $httpClient = null,
        private readonly float $timeout = self::TIMEOUT,
        private readonly float $maxDuration = self::MAX_DURATION,
    ) {
    }

    public function setLogLevel(string $logLevel): void
    {
        $this->logLevel = $logLevel;
    }

    /**
     * @param array<string, string> $params
     *
     * @throws TransportExceptionInterface
     * @throws ClientExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ServerExceptionInterface
     */
    protected function sendRequest(string $path, array $params = [], string $method = 'POST'): string
    {
        $start = microtime(true);
        $response = $this->httpClient()->request($method, $path, [
            'base_uri' => $this->baseUrl,
            // an injected client may default to buffer=false: an error body would then be gone once the HTTP exception has read it
            'buffer' => true,
            'verify_peer' => !$this->ignoreSslErrors,
            'verify_host' => !$this->ignoreSslErrors,
            'timeout' => $this->timeout,
            'max_duration' => $this->maxDuration,
            'headers' => [
                'X-Api-Key' => $this->apiKey,
                'Accept' => 'application/json',
            ],
            'body' => $params,
        ]);
        $content = $response->getContent();
        $duration = microtime(true) - $start;

        $this->log(
            'verterclient.request',
            array_merge(['api_url' => $this->baseUrl . $path, 'duration' => $duration, 'status_code' => $response->getStatusCode()], $params)
        );

        return $content;
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function log(string|\Stringable $message, array $context = []): void
    {
        $this->logger->log($this->logLevel, $message, $context);
    }

    private function httpClient(): HttpClientInterface
    {
        return $this->httpClient ??= HttpClient::create();
    }
}
