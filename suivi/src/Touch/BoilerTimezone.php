<?php

declare(strict_types=1);

namespace App\Touch;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class BoilerTimezone extends \DateTimeZone
{
    public function __construct(
        #[Autowire(env: 'TOUCH_TIMEZONE')]
        string $name,
    ) {
        parent::__construct($name);
    }
}
