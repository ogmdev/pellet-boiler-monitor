<?php

declare(strict_types=1);

namespace App\Tests\HomeAutomation;

use App\HomeAutomation\Publisher;
use PHPUnit\Framework\Assert;

final class InMemoryPublisher implements Publisher
{
    public bool $enabled = true;

    /** @var list<array<string, string>> */
    public array $publications = [];

    public ?\Throwable $failure = null;

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function publish(array $retainedMessages): void
    {
        if ($this->failure instanceof \Throwable) {
            throw $this->failure;
        }
        $this->publications[] = $retainedMessages;
    }

    /**
     * @return array<mixed>
     */
    public function message(int $publication, string $topic): array
    {
        $message = json_decode($this->publications[$publication][$topic], true, flags: \JSON_THROW_ON_ERROR);
        Assert::assertIsArray($message);

        return $message;
    }
}
