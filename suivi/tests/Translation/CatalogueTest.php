<?php

declare(strict_types=1);

namespace App\Tests\Translation;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CatalogueTest extends KernelTestCase
{
    public function testEveryKeyOfTheCodeIsTranslatedAndEveryTranslationIsUsed(): void
    {
        $result = self::runCommand('debug:translation', ['locale' => 'fr', '--domain' => 'messages']);

        $this->assertCommandIsSuccessful($result, $result->getDisplay());
    }
}
