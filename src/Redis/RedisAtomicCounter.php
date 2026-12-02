<?php

declare(strict_types=1);

namespace Konayuki\Redis;

use Konayuki\AtomicCounter;

/**
 * Redis-backed atomic counter — for distributed (multi-host) deployments.
 *
 * Uses a single Lua script that atomically INCRs the key and sets EXPIRE on first
 * creation (replicating ApcuAtomicCounter's TTL semantics). Survives across all
 * hosts that share the same Redis instance.
 *
 * Requires a phpredis (\Redis) client, or one with the same API:
 *   - eval(string $script, array $args, int $numKeys): mixed
 *   - set(string $key, mixed $value, mixed $options): mixed
 *
 * Predis is not supported: its eval() takes the key count before the keys, and SET
 * returns a Status object rather than true.
 */
final readonly class RedisAtomicCounter implements AtomicCounter
{
    private const string SENTINEL_BASE = '__konayuki_alive__';

    private string $sentinelKey;

    private \Closure $eval;

    private \Closure $set;

    private const string NEXT_SEQUENCE_SCRIPT = <<<'LUA'
        local key = KEYS[1]
        local initial = tonumber(ARGV[1])
        local ttl = tonumber(ARGV[2])
        if redis.call('EXISTS', key) == 0 then
            redis.call('SET', key, initial)
            if ttl > 0 then
                redis.call('EXPIRE', key, ttl)
            end
            return initial
        end
        return redis.call('INCR', key)
        LUA;

    public function __construct(
        object $client,
        public string $keyPrefix = '',
    ) {
        $eval = [$client, 'eval'];
        $set = [$client, 'set'];
        if (! is_callable($eval) || ! is_callable($set)) {
            throw new \InvalidArgumentException(
                'Redis client must expose eval() and set() methods (phpredis).'
            );
        }
        $this->eval = $eval(...);
        $this->set = $set(...);
        // Sentinel is per host+PID so every process independently detects a Redis flush.
        $this->sentinelKey = sprintf('%s%s:%s:%d', $keyPrefix, self::SENTINEL_BASE, gethostname(), getmypid());
    }

    #[\Override]
    public function nextSequence(string $key, int $initialValue, int $ttlSeconds): int
    {
        $fullKey = $this->keyPrefix.$key;
        $result = ($this->eval)(self::NEXT_SEQUENCE_SCRIPT, [$fullKey, (string) $initialValue, (string) $ttlSeconds], 1);
        if (! is_int($result)) {
            throw new \RuntimeException("Redis nextSequence failed for key: {$fullKey}");
        }

        return $result;
    }

    #[\Override]
    public function wasReinitialized(): bool
    {
        $result = ($this->set)($this->sentinelKey, '1', ['NX']);

        return $result === true || $result === 'OK';
    }
}
