<?php

namespace VerterClient\Client;

use DateTimeImmutable;
use DateTimeInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use VerterClient\Client\Exception\VerterFormatException;
use VerterClient\Client\Exception\VerterTransportException;
use VerterClient\Client\Object\RateItem;
use Throwable;

class RateClient extends BaseClient
{
    private const string RATE_PATH = '/api/v1/rates';

    /**
     * @throws VerterTransportException
     * @throws VerterFormatException
     */
    public function getRate(string $base, string $quote, string $channel, ?DateTimeInterface $date = null): ?RateItem
    {
        try {
            $content = $this->sendRequest(self::RATE_PATH, [
                'base' => $base,
                'quote' => $quote,
                'channel' => $channel,
                'date' => $date ? $date->format('Y-m-d H:i:s') : new DateTimeImmutable()->format('Y-m-d H:i:s')
            ]);
        } catch (Throwable $e) {
            $notFound = self::rateNotFound($e);
            if ($notFound !== null) {
                $this->log('verterclient.rate_not_found', ['base' => $base, 'quote' => $quote, 'channel' => $channel, 'errors' => $notFound]);

                return null;
            }

            $this->log('verterclient.error.client', ['base' => $base, 'quote' => $quote, 'channel' => $channel, 'message' => $e->getMessage()]);

            throw new VerterTransportException($e->getMessage(), 0, $e);
        }

        try {
            /** @var array{data?: array{set_at: string, collected_at: string, channel: string, source: string, base: string, quote: string, rate: float|int|string, intermediate?: array<array<string, mixed>>}} $data */
            $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            $this->log('verterclient.error.json', ['base' => $base, 'quote' => $quote, 'channel' => $channel, 'message' => $e->getMessage(), 'content' => mb_substr($content, 0, 1000)]);

            throw new VerterFormatException($e->getMessage(), 0, $e);
        }

        return ($data['data'] ?? false) ? RateItem::createFromJson($data['data']) : null;
    }

    /**
     * Verter answers a pair it has no rate for with HTTP 404 and its own error body ({"status":"error",...}):
     * that is the documented null, not a failure. Any other 404 (a wrong base URL, a proxy) stays a failure.
     *
     * @return string|null Verter's message when $e is that answer; null too when its body cannot be read
     */
    private static function rateNotFound(Throwable $e): ?string
    {
        try {
            if (!$e instanceof HttpExceptionInterface || $e->getResponse()->getStatusCode() !== 404) {
                return null;
            }

            $body = json_decode($e->getResponse()->getContent(false), true);
        } catch (Throwable) {
            return null; // the body could not be read (a timeout): stays the transport error $e
        }

        if (!is_array($body) || ($body['status'] ?? null) !== 'error' || !is_string($body['errors'] ?? null)) {
            return null;
        }

        return $body['errors'];
    }
}
