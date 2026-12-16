<?php

declare(strict_types=1);

namespace App\Touch;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final readonly class TouchClient
{
    private const int VARIABLES_PER_REQUEST = 40;
    private const string SESSION_KEY = 'touch.session';

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheItemPoolInterface $cache,
        #[Autowire(env: 'TOUCH_URL')]
        private string $url,
        #[Autowire(env: 'TOUCH_USERNAME')]
        private string $username,
        #[Autowire(env: 'TOUCH_PASSWORD')]
        private string $password,
    ) {
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, TouchVariable>
     */
    public function readVariables(array $names, float $secondsPerRequest = 0): array
    {
        $variables = [];
        foreach (array_chunk($names, self::VARIABLES_PER_REQUEST) as $batch) {
            $response = $this->request('POST', '/?action=get&attr=1', [
                'headers' => ['Content-Type' => 'application/x-www-form-urlencoded; charset=UTF-8', 'Accept-Language' => 'fr'],
                'body' => json_encode($batch, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES),
            ], $secondsPerRequest);
            foreach ($this->decode($response) as $item) {
                if (\is_array($item)) {
                    $variable = TouchVariable::fromResponse($item);
                    $variables[$variable->name] = $variable;
                }
            }
        }

        if ([] === array_filter($variables, static fn (TouchVariable $variable): bool => null !== $variable->value())) {
            $this->cache->deleteItem(self::SESSION_KEY);

            throw new TouchConnectionException('La chaudière n\'a renvoyé aucune valeur.');
        }

        return $variables;
    }

    public function downloadLogfile(string $name): ?string
    {
        $response = $this->request('GET', '/logfiles/pelletronic/'.rawurlencode($name));

        return 404 === $response->getStatusCode() ? null : $response->getContent();
    }

    /**
     * @return array<mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        try {
            $data = json_decode($response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $this->cache->deleteItem(self::SESSION_KEY);

            throw $exception;
        }
        if (!\is_array($data)) {
            $this->cache->deleteItem(self::SESSION_KEY);

            throw new TouchConnectionException('Réponse inattendue de la chaudière.');
        }

        return $data;
    }

    private function session(float $secondsPerRequest): string
    {
        $item = $this->cache->getItem(self::SESSION_KEY);
        $session = $item->get();
        if ($item->isHit() && \is_string($session)) {
            return $session;
        }

        $session = $this->logIn($secondsPerRequest);
        $this->cache->save($item->set($session));

        return $session;
    }

    /**
     * @param array{headers?: array<string, string>, body?: string} $options
     */
    private function request(string $method, string $path, array $options = [], float $secondsPerRequest = 0): ResponseInterface
    {
        if ('' === $this->url) {
            throw new TouchConnectionException('TOUCH_URL n\'est pas renseignée : indiquez l\'adresse de la chaudière sur le réseau local.');
        }
        for ($attempt = 0; $attempt < 2; ++$attempt) {
            $options['headers'] = ['Cookie' => 'pksession='.$this->session($secondsPerRequest)] + ($options['headers'] ?? []);
            $response = $this->httpClient->request($method, rtrim($this->url, '/').$path, $options + ['max_redirects' => 0, 'timeout' => 30, 'max_duration' => $secondsPerRequest]);
            $status = $response->getStatusCode();
            if (403 === $status || 401 === $status || ($status >= 300 && $status < 400)) {
                $this->cache->deleteItem(self::SESSION_KEY);
                continue;
            }
            if (404 !== $status && $status >= 400) {
                throw new TouchConnectionException(\sprintf('La chaudière a répondu %d à %s %s.', $status, $method, $path));
            }

            return $response;
        }

        throw new TouchConnectionException('La chaudière refuse la session après une nouvelle connexion.');
    }

    private function logIn(float $secondsPerRequest): string
    {
        if ('' === $this->username || '' === $this->password) {
            throw new TouchConnectionException('TOUCH_USERNAME et TOUCH_PASSWORD ne sont pas renseignés.');
        }

        $response = $this->httpClient->request('POST', rtrim($this->url, '/').'/index.cgi', [
            'body' => ['username' => $this->username, 'password' => $this->password, 'language' => 'fr', 'submit' => 'Connexion'],
            'max_redirects' => 0,
            'timeout' => 30,
            'max_duration' => $secondsPerRequest,
        ]);

        foreach ($response->getHeaders(false)['set-cookie'] ?? [] as $cookie) {
            if (1 === preg_match('/^pksession=([^;]+)/', $cookie, $match) && '0' !== $match[1]) {
                return $match[1];
            }
        }

        throw new TouchConnectionException('Connexion à la chaudière refusée : vérifiez TOUCH_USERNAME et TOUCH_PASSWORD.');
    }
}
