<?php

declare(strict_types=1);

namespace App\Acquisition;

use App\Entity\Reading;
use App\Touch\TouchClient;
use App\Touch\TouchConnectionException;
use App\Touch\TouchLock;
use App\Touch\TouchVariables;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

final readonly class LiveReading
{
    public const int CACHE_SECONDS = 30;
    public const int SECONDS_AFTER_FAILURE = 60;
    public const int REFRESH_SECONDS = 60;
    private const int SECONDS_PER_REQUEST = 12;
    private const string CACHE_KEY = 'live_reading';

    public function __construct(
        private TouchClient $client,
        private TouchLock $touchLock,
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
    ) {
    }

    public function reading(): ?Reading
    {
        $item = $this->cache->getItem(self::CACHE_KEY);
        if ($item->isHit()) {
            return $this->cached($item);
        }

        return $this->touchLock->runUnlessBusy(function (): ?Reading {
            $item = $this->cache->getItem(self::CACHE_KEY);
            if ($item->isHit()) {
                return $this->cached($item);
            }

            $reading = $this->readOrNull();
            $item->expiresAfter($reading instanceof Reading ? self::CACHE_SECONDS : self::SECONDS_AFTER_FAILURE);
            $this->cache->save($item->set($reading));

            return $reading;
        });
    }

    public function readWaitingForTheLock(): ?Reading
    {
        return $this->touchLock->waitThenRun($this->readOrNull(...));
    }

    private function cached(CacheItemInterface $item): ?Reading
    {
        $reading = $item->get();

        return $reading instanceof Reading ? $reading : null;
    }

    private function readOrNull(): ?Reading
    {
        try {
            $variables = $this->client->readVariables([...TouchVariables::READING, TouchVariables::CLOCK], self::SECONDS_PER_REQUEST);
        } catch (TouchConnectionException|HttpClientException|\JsonException) {
            return null;
        }

        return Reading::fromVariables($this->clock->withTimeZone('UTC')->now(), $variables);
    }
}
