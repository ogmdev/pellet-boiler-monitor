<?php

declare(strict_types=1);

namespace App\Tests\Touch;

use App\Touch\TouchVariables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TouchVariablesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function labels(): iterable
    {
        yield 'libellé de l\'application' => [TouchVariables::BURNER_HOURS, '???', 'Chaudière · Heures de brûleur'];
        yield 'circuit de chauffage' => ['CAPPL:LOCAL.hk[1].heizgrenze_heizen', 'Lim Text confort', 'Chauffage 2 · Limite de chauffe confort'];
        yield 'mode de l\'eau chaude' => ['CAPPL:LOCAL.ww[0].betriebsart[1]', 'Mode', 'ECS · Mode'];
        yield 'variable locale sans organe' => [TouchVariables::FAULTS, '', 'Défauts en mémoire'];
        yield 'libellé du Touch à défaut' => ['CAPPL:FA[0].L_unterdruck', 'Dépression', 'Chaudière · Dépression'];
        yield 'nom de la variable sans libellé du Touch' => ['CAPPL:FA[0].L_unterdruck', '???', 'Chaudière · L_unterdruck'];
        yield 'variable hors préfixe connu' => ['CAPPL:XX.inconnue', '', 'CAPPL:XX.inconnue'];
    }

    #[DataProvider('labels')]
    public function testLabel(string $name, string $touchLabel, string $expected): void
    {
        self::assertSame($expected, TouchVariables::label($name, $touchLabel));
    }
}
