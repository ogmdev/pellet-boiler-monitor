<?php

declare(strict_types=1);

namespace App\HomeAutomation;

interface Publisher
{
    public function isEnabled(): bool;

    /**
     * @param array<string, string> $retainedMessages
     */
    public function publish(array $retainedMessages): void;
}
