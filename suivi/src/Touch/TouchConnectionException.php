<?php

declare(strict_types=1);

namespace App\Touch;

use Symfony\Component\Messenger\Exception\UnrecoverableExceptionInterface;

final class TouchConnectionException extends \RuntimeException implements UnrecoverableExceptionInterface
{
}
