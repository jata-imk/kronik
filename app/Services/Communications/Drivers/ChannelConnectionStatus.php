<?php

namespace App\Services\Communications\Drivers;

final readonly class ChannelConnectionStatus
{
    /**
     * @param  array<int, string>  $blockers
     */
    public function __construct(
        public bool $configured,
        public bool $blockedWhenUnconfigured,
        public string $stepDetail,
        public string $headline,
        public array $blockers,
    ) {}
}
