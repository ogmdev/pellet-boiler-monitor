<?php

declare(strict_types=1);

namespace App\Tests\Touch;

use App\Tests\ServiceAccess;
use App\Touch\TouchLabels;
use App\Touch\TouchVariables;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

final class TouchLabelsTest extends KernelTestCase
{
    use ServiceAccess;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function frenchLabels(): iterable
    {
        yield 'libellé de l\'application' => [TouchVariables::BURNER_HOURS, 'Chaudière · Heures de brûleur'];
        yield 'circuit de chauffage' => ['CAPPL:LOCAL.hk[1].heizgrenze_heizen', 'Chauffage 2 · Limite de chauffe confort'];
        yield 'mode de l\'eau chaude' => ['CAPPL:LOCAL.ww[0].betriebsart[1]', 'ECS · Mode'];
        yield 'variable locale sans organe' => [TouchVariables::FAULTS, 'Défauts en mémoire'];
        yield 'réglage de la chaudière rangé avec les variables locales' => ['CAPPL:LOCAL.ke_temp_min', 'Chaudière · Température minimale'];
        yield 'nom de la variable à défaut de libellé' => ['CAPPL:FA[0].L_unterdruck', 'Chaudière · L_unterdruck'];
        yield 'variable hors préfixe connu' => ['CAPPL:XX.inconnue', 'CAPPL:XX.inconnue'];
    }

    #[DataProvider('frenchLabels')]
    public function testTheFrenchCatalogueNamesTheVariable(string $variable, string $expected): void
    {
        self::assertSame($expected, self::service(TouchLabels::class)->label($variable));
    }

    public function testTheLabelFollowsTheCatalogueOfTheLocale(): void
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['touch.component.hot_water' => 'Hot water', 'touch.variable.mode' => 'Mode'], 'en');

        self::assertSame('Hot water · Mode', new TouchLabels($translator)->label('CAPPL:LOCAL.ww[0].betriebsart[1]'));
    }
}
