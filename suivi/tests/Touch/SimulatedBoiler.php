<?php

declare(strict_types=1);

namespace App\Tests\Touch;

use PHPUnit\Framework\Assert;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class SimulatedBoiler
{
    public const string SESSION = 'session-simulee';

    public int $connections = 0;

    public bool $sessionExpired = false;

    public ?string $rawResponse = null;

    public int $unansweredRequests = 0;

    /** @var array<string, string> */
    public array $logfiles = [];

    /** @var array<string, array{0: string, 1?: string, 2?: string, 3?: string, 4?: string}> */
    public array $variables = [
        'CAPPL:FA[0].L_kesselstatus' => ['6', '', 'Etat Chaud', '', 'Réamorcage|Démarrage|Allumage|Allumage stab|Combustion|Fin Comb|Arrêt'],
        'CAPPL:FA[0].L_kesseltemperatur' => ['765', '10', 'T Chaudière', '°C'],
        'CAPPL:LOCAL.L_aussentemperatur_ist' => ['120', '10', 'T extérieure', '°C'],
        'CAPPL:FA[0].L_brennerstarts' => ['47642', '', 'Dém brûleur', '???'],
        'CAPPL:FA[0].L_fuellstand_aktuell' => ['2675', '', 'Niveau actuel', 'kg'],
        'CAPPL:FA[0].L_brennerlaufzeit_anzeige' => ['5068', '', '???', 'h'],
        'CAPPL:LOCAL.L_zaehler_fehler' => ['0', '', ''],
        'CAPPL:LOCAL.hk[0].heizgrenze_heizen' => ['160', '10', 'Lim Text confort', '°C'],
        'CAPPL:FA[0].pe_kesseltemperatur_soll' => ['66', '', 'T chaudière cons', '°C'],
    ];

    /**
     * @param array{normalized_headers?: array<string, list<string>>, body?: string} $options
     */
    public function __invoke(string $method, string $url, array $options): ResponseInterface
    {
        if ($this->unansweredRequests > 0) {
            --$this->unansweredRequests;

            return new MockResponse('', ['error' => 'Failed to connect to chaudiere.test port 80']);
        }

        $path = substr($url, \strlen('http://chaudiere.test'));
        $cookie = $options['normalized_headers']['cookie'][0] ?? '';
        $authenticated = 'Cookie: pksession='.self::SESSION === $cookie;

        if ('POST' === $method && '/index.cgi' === $path) {
            ++$this->connections;
            $this->sessionExpired = false;
            $valid = 'username=maison&password=mot-de-passe-de-test&language=fr&submit=Connexion' === ($options['body'] ?? '');

            return new MockResponse('', [
                'http_code' => 302,
                'response_headers' => ['Location: /index.cgi', 'Set-Cookie: pksession='.($valid ? self::SESSION : '0').'; path=/'],
            ]);
        }

        if (!$authenticated || $this->sessionExpired) {
            return new MockResponse('', ['http_code' => 'GET' === $method ? 302 : 403, 'response_headers' => ['Location: /login.cgi']]);
        }

        if ('POST' === $method && '/?action=get&attr=1' === $path) {
            if (null !== $this->rawResponse) {
                return new MockResponse($this->rawResponse);
            }
            $names = json_decode($options['body'] ?? '', true, flags: \JSON_THROW_ON_ERROR);
            Assert::assertIsList($names);
            Assert::assertContainsOnlyString($names);

            return new MockResponse(json_encode(array_map($this->response(...), $names), \JSON_THROW_ON_ERROR));
        }

        if ('GET' === $method && str_starts_with($path, '/logfiles/pelletronic/')) {
            $name = basename($path);

            return isset($this->logfiles[$name]) ? new MockResponse($this->logfiles[$name]) : new MockResponse('', ['http_code' => 404]);
        }

        return new MockResponse('', ['http_code' => 404]);
    }

    /**
     * @return array<string, string>
     */
    private function response(string $name): array
    {
        if (!isset($this->variables[$name])) {
            return ['name' => $name, 'value' => '???', 'status' => 'ERROR'];
        }
        $variable = $this->variables[$name];

        return [
            'name' => $name,
            'value' => $variable[0],
            'divisor' => $variable[1] ?? '',
            'shortText' => $variable[2] ?? $name,
            'unitText' => $variable[3] ?? '',
            'formatTexts' => $variable[4] ?? '',
            'status' => 'OK',
        ];
    }
}
