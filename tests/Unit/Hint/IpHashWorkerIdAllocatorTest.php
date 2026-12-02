<?php

declare(strict_types=1);

namespace Konayuki\Tests\Unit\Hint;

use Konayuki\Hint\IpHashWorkerIdAllocator;
use Konayuki\Layout;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IpHashWorkerIdAllocatorTest extends TestCase
{
    #[Test]
    public function returns_value_within_max_workers(): void
    {
        // Arrange
        $allocator = new IpHashWorkerIdAllocator(ipOverride: '10.0.5.42', maxWorkers: 1024);

        // Act
        $id = $allocator->acquire();

        // Assert
        self::assertGreaterThanOrEqual(0, $id, 'worker_id must be >= 0');
        self::assertLessThan(1024, $id, 'worker_id must be < maxWorkers');
    }

    #[Test]
    public function is_deterministic_for_same_ip(): void
    {
        // Arrange
        $a = new IpHashWorkerIdAllocator(ipOverride: '192.168.1.10');
        $b = new IpHashWorkerIdAllocator(ipOverride: '192.168.1.10');

        // Act + Assert
        self::assertSame($a->acquire(), $b->acquire(), 'same IP must yield same worker_id');
    }

    #[Test]
    public function handles_ipv6_address(): void
    {
        // Arrange — IpHash does not require IPv4 (unlike IpLastOctet)
        $allocator = new IpHashWorkerIdAllocator(ipOverride: '2001:db8::1', maxWorkers: 1024);

        // Act
        $id = $allocator->acquire();

        // Assert
        self::assertGreaterThanOrEqual(0, $id, 'IPv6 hash falls in valid range');
        self::assertLessThan(1024, $id, 'IPv6 hash falls in valid range');
    }

    #[Test]
    public function from_layout_constrains_to_layout_max_workers(): void
    {
        // Arrange — layout with non-default workerBits
        $layout = new Layout(epochMs: 0, timestampBits: 41, workerBits: 8, sequenceBits: 14);
        $allocator = IpHashWorkerIdAllocator::fromLayout($layout, ipOverride: '10.0.0.5');

        // Act
        $id = $allocator->acquire();

        // Assert
        self::assertGreaterThanOrEqual(0, $id, 'worker_id must be >= 0');
        self::assertLessThanOrEqual($layout->maxWorkerId, $id, 'worker_id must not exceed layout max');
    }

    #[Test]
    public function from_layout_matches_manual_construction(): void
    {
        // Arrange
        $layout = Layout::default();
        $ip = '192.168.1.99';

        $via_factory = IpHashWorkerIdAllocator::fromLayout($layout, ipOverride: $ip);
        $manually = new IpHashWorkerIdAllocator(ipOverride: $ip, maxWorkers: $layout->maxWorkerId + 1);

        // Assert — both must yield the same worker_id
        self::assertSame($via_factory->acquire(), $manually->acquire(), 'fromLayout matches manual construction');
    }

    #[Test]
    public function typically_distributes_adjacent_subnet_ips(): void
    {
        // Arrange — 16 adjacent IPs in same /28 should distribute non-trivially
        $workers = [];
        for ($i = 1; $i <= 16; $i++) {
            $workers[] = (new IpHashWorkerIdAllocator(ipOverride: "10.0.0.{$i}", maxWorkers: 1024))->acquire();
        }

        // Assert — at least some variation (crc32 avalanche should give >= 10 distinct of 16)
        $unique = count(array_unique($workers));
        self::assertGreaterThanOrEqual(10, $unique, 'crc32 avalanche must spread adjacent IPs');
    }
}
