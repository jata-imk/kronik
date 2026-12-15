<?php

namespace App\Services\Communications;

use App\Services\Communications\Drivers\ChannelDriver;
use InvalidArgumentException;

final class ChannelRegistry
{
    /** @var array<string, ChannelDriver> */
    private array $drivers = [];

    /** @param  iterable<ChannelDriver>  $drivers */
    public function __construct(iterable $drivers)
    {
        foreach ($drivers as $driver) {
            $this->drivers[$driver->key()] = $driver;
        }
    }

    /** @return array<int, ChannelDriver> */
    public function all(): array
    {
        return array_values($this->drivers);
    }

    /** @return array<int, string> */
    public function keys(): array
    {
        return array_keys($this->drivers);
    }

    public function has(string $channel): bool
    {
        return isset($this->drivers[$channel]);
    }

    public function get(string $channel): ChannelDriver
    {
        if (! isset($this->drivers[$channel])) {
            throw new InvalidArgumentException("No existe un adaptador registrado para el canal [{$channel}].");
        }

        return $this->drivers[$channel];
    }

    /** @return array<int, string> */
    public function templateChannelKeys(): array
    {
        return array_values(array_map(
            static fn (ChannelDriver $driver): string => $driver->key(),
            array_filter($this->drivers, static fn (ChannelDriver $driver): bool => $driver->usesGlobalTemplates()),
        ));
    }

    /** @return array<int, string> */
    public function checkableChannelKeys(): array
    {
        return array_values(array_map(
            static fn (ChannelDriver $driver): string => $driver->key(),
            array_filter($this->drivers, static fn (ChannelDriver $driver): bool => $driver->supportsConnectionCheck()),
        ));
    }

    /** @return array<string, array{templates: bool, attachments: bool, replies: bool, delivery_receipts: bool, read_receipts: bool}> */
    public function capabilities(): array
    {
        $result = [];
        foreach ($this->drivers as $key => $driver) {
            $result[$key] = $driver->capabilities();
        }

        return $result;
    }

    /**
     * @return array<int, array{value: string, label: string, description: string, icon: string, uses_global_templates: bool, supports_connection_check: bool}>
     */
    public function options(): array
    {
        return array_map(
            static fn (ChannelDriver $driver): array => [
                'value' => $driver->key(),
                'label' => $driver->label(),
                'description' => $driver->description(),
                'icon' => $driver->icon(),
                'uses_global_templates' => $driver->usesGlobalTemplates(),
                'supports_connection_check' => $driver->supportsConnectionCheck(),
            ],
            $this->all(),
        );
    }

    /**
     * @return array<int, array{value: string, label: string, description: string, icon: string, uses_global_templates: bool, supports_connection_check: bool}>
     */
    public function templateOptions(): array
    {
        return array_values(array_filter(
            $this->options(),
            static fn (array $option): bool => $option['uses_global_templates'],
        ));
    }

    /** @return array<string, string> */
    public function labels(): array
    {
        $labels = [];
        foreach ($this->drivers as $key => $driver) {
            $labels[$key] = $driver->label();
        }

        return $labels;
    }
}
