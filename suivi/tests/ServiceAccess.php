<?php

declare(strict_types=1);

namespace App\Tests;

trait ServiceAccess
{
    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = static::getContainer()->get($class);
        if (!$service instanceof $class) {
            throw new \LogicException(\sprintf('Service %s introuvable.', $class));
        }

        return $service;
    }
}
