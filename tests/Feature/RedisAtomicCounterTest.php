<?php

declare(strict_types=1);

namespace Konayuki\Tests\Feature;

use Konayuki\Redis\RedisAtomicCounter;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * RedisAtomicCounter を実際の Redis（phpredis）に対して動かし、Lua スクリプトとセンチネルの扱いを確認する。
 * 接続先は KONAYUKI_REDIS_HOST / KONAYUKI_REDIS_PORT（CI と docker compose の app サービスで設定済み）。
 */
#[RequiresPhpExtension('redis')]
final class RedisAtomicCounterTest extends TestCase
{
    private \Redis $redis;

    private string $prefix;

    #[\Override]
    protected function setUp(): void
    {
        $this->redis = new \Redis;
        try {
            $connected = $this->redis->connect((string) (getenv('KONAYUKI_REDIS_HOST') ?: '127.0.0.1'), (int) (getenv('KONAYUKI_REDIS_PORT') ?: 6379), 1.0);
        } catch (\RedisException $e) {
            self::markTestSkipped('Redis に接続できない: '.$e->getMessage());
        }
        if ($connected !== true) {
            self::markTestSkipped('Redis に接続できない');
        }
        $this->prefix = 'konayuki-test:'.bin2hex(random_bytes(4)).':';
    }

    #[\Override]
    protected function tearDown(): void
    {
        $keys = $this->redis->keys($this->prefix.'*');
        if (is_array($keys) && $keys !== []) {
            $this->redis->del($keys);
        }
        $this->redis->close();
    }

    #[Test]
    public function the_sequence_starts_at_the_initial_value_and_expires_only_when_a_ttl_is_given(): void
    {
        // Given
        $counter = new RedisAtomicCounter($this->redis, keyPrefix: $this->prefix);

        // When
        $sequence = [
            $counter->nextSequence('with-ttl', 5, 60),
            $counter->nextSequence('with-ttl', 5, 60),
            $counter->nextSequence('with-ttl', 5, 60),
        ];
        $counter->nextSequence('without-ttl', 0, 0);

        // Then
        self::assertSame([5, 6, 7], $sequence, '初回は初期値、以降は 1 ずつ増えること');
        $ttl = $this->redis->ttl($this->prefix.'with-ttl');
        self::assertTrue(is_int($ttl) && $ttl > 0 && $ttl <= 60, 'TTL を指定したキーには、その秒数以内の有効期限が付くこと');
        self::assertSame(-1, $this->redis->ttl($this->prefix.'without-ttl'), 'TTL が 0 のキーには有効期限が付かないこと');
    }

    #[Test]
    public function a_flushed_redis_is_reported_as_reinitialized(): void
    {
        // Given: このプロセスのセンチネルはまだ無い
        $counter = new RedisAtomicCounter($this->redis, keyPrefix: $this->prefix);
        $first = $counter->wasReinitialized();
        $second = $counter->wasReinitialized();

        // When: Redis が消える（FLUSHDB の代わりに、このテストのキーだけを消す）
        $this->redis->del($this->redis->keys($this->prefix.'*'));
        $afterFlush = $counter->wasReinitialized();

        // Then
        self::assertTrue($first, 'センチネルが無いときは再初期化と判定すること');
        self::assertFalse($second, 'センチネルを書いた後は再初期化と判定しないこと');
        self::assertTrue($afterFlush, 'センチネルが消えたら再び再初期化と判定すること');
    }
}
