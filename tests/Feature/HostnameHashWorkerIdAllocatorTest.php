<?php

declare(strict_types=1);

namespace Konayuki\Tests\Feature;

use Konayuki\Hint\HostnameHashWorkerIdAllocator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ホスト名を上書きしないとき、実行中ホストの gethostname() から worker_id を決めることを確認する。
 * ハッシュの分布や範囲の場合分けは Unit の HostnameHashWorkerIdAllocatorTest で検証する。
 */
final class HostnameHashWorkerIdAllocatorTest extends TestCase
{
    #[Test]
    public function the_real_hostname_yields_a_worker_id_within_range(): void
    {
        // Given: ホスト名の上書きなし
        $allocator = new HostnameHashWorkerIdAllocator(maxWorkers: 1024);

        // When
        $id = $allocator->acquire();

        // Then
        self::assertGreaterThanOrEqual(0, $id, '実際のホスト名から 0 以上の worker_id が得られること');
        self::assertLessThan(1024, $id, '実際のホスト名から maxWorkers 未満の worker_id が得られること');
    }
}
