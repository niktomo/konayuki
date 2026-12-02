<?php

declare(strict_types=1);

namespace Konayuki\Tests\Unit\Redis;

use Konayuki\Redis\RedisAtomicCounter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * RedisAtomicCounter と Redis クライアントの受け渡しを、外部境界であるクライアントの偽物で確かめる。
 * Lua スクリプトそのものの動きは実際の Redis が必要なため、ここでは扱わない。
 */
final class RedisAtomicCounterTest extends TestCase
{
    #[Test]
    public function a_client_without_eval_and_set_is_rejected(): void
    {
        // Assert
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Redis client must expose eval() and set() methods (phpredis).');

        // Act
        new RedisAtomicCounter(new \stdClass);
    }

    #[Test]
    public function next_sequence_returns_the_value_the_script_returns_for_the_prefixed_key(): void
    {
        // Arrange
        $client = new FakeRedisClient(evalResult: 7);
        $counter = new RedisAtomicCounter($client, keyPrefix: 'app:');

        // Act
        $sequence = $counter->nextSequence('seq', 3, 60);

        // Assert
        $this->assertSame(7, $sequence, 'スクリプトが返した整数がそのまま返ること');
        $this->assertSame([['app:seq', '3', '60'], 1], [$client->evalCalls[0][1], $client->evalCalls[0][2]], '接頭辞付きのキー・初期値・TTL を 1 つのキーとして渡すこと');
    }

    #[Test]
    public function next_sequence_fails_when_the_script_does_not_return_an_integer(): void
    {
        // Arrange — Redis のエラー時、phpredis は false を返す
        $counter = new RedisAtomicCounter(new FakeRedisClient(evalResult: false));

        // Assert
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Redis nextSequence failed for key: seq');

        // Act
        $counter->nextSequence('seq', 0, 0);
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function setResults(): iterable
    {
        yield 'phpredis: 新しく書けた (true)' => [true, true];
        yield "'OK' を返すクライアント: 新しく書けた" => ['OK', true];
        yield 'すでにある (false)' => [false, false];
        yield 'すでにある (null)' => [null, false];
    }

    #[Test]
    #[DataProvider('setResults')]
    public function reinitialization_is_reported_only_when_the_sentinel_was_newly_written(mixed $setResult, bool $expected): void
    {
        // Arrange
        $counter = new RedisAtomicCounter(new FakeRedisClient(setResult: $setResult));

        // Act
        $reinitialized = $counter->wasReinitialized();

        // Assert
        $this->assertSame($expected, $reinitialized, 'センチネルを新しく書けたとき（= Redis が消えていたとき）だけ再初期化と判定すること');
    }
}
