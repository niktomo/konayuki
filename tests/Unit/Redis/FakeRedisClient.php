<?php

declare(strict_types=1);

namespace Konayuki\Tests\Unit\Redis;

/**
 * Stands in for phpredis / Predis: records eval() calls and returns fixed results.
 */
final class FakeRedisClient
{
    /** @var list<array{string, list<string>, int}> */
    public array $evalCalls = [];

    public function __construct(
        private readonly mixed $evalResult = 1,
        private readonly mixed $setResult = true,
    ) {}

    /** @param list<string> $args */
    public function eval(string $script, array $args, int $numKeys): mixed
    {
        $this->evalCalls[] = [$script, $args, $numKeys];

        return $this->evalResult;
    }

    /** @param array<int|string, mixed> $options */
    public function set(string $key, string $value, array $options): mixed
    {
        return $this->setResult;
    }
}
