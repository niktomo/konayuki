<?php

declare(strict_types=1);

namespace Konayuki;

final class FrozenClock implements Clock
{
    public function __construct(private int $nowMs) {}

    #[\Override]
    public function nowMs(): int
    {
        return $this->nowMs;
    }

    #[\Override]
    public function sleepMicroseconds(int $microseconds): void
    {
        $this->nowMs += (int) ceil($microseconds / 1000);
    }

    public function advance(int $ms): void
    {
        $this->nowMs += $ms;
    }
}
