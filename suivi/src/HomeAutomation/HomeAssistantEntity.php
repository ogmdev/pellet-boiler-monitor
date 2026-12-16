<?php

declare(strict_types=1);

namespace App\HomeAutomation;

final readonly class HomeAssistantEntity
{
    public function __construct(
        public string $key,
        public string $name,
        public string $platform = 'sensor',
        public ?string $variable = null,
        public ?string $deviceClass = null,
        public ?string $stateClass = null,
        public ?string $unit = null,
        public bool $diagnostic = false,
        public bool $integer = false,
    ) {
    }

    /**
     * @return array<string, string|int>
     */
    public function configuration(int $secondsBeforeExpiry, ?string $stateTopic = null): array
    {
        return array_filter([
            'p' => $this->platform,
            'state_topic' => $stateTopic,
            'name' => $this->name,
            'unique_id' => HomeAssistantBoiler::IDENTIFIER.'_'.$this->key,
            'value_template' => '{{ value_json.'.$this->key.' }}',
            'device_class' => $this->deviceClass,
            'state_class' => $this->stateClass,
            'unit_of_measurement' => $this->unit,
            'entity_category' => $this->diagnostic ? 'diagnostic' : null,
            'expire_after' => $secondsBeforeExpiry,
        ], static fn (string|int|null $value): bool => null !== $value);
    }
}
