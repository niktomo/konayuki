<?php

declare(strict_types=1);

namespace Konayuki\Tests\Feature;

use Konayuki\Apcu\ApcuAtomicCounter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ApcuAtomicCounterTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        if (! extension_loaded('apcu') || ! ini_get('apc.enable_cli')) {
            self::markTestSkipped('APCu extension or apc.enable_cli not available');
        }
        apcu_clear_cache();
    }

    #[Test]
    public function next_sequence_returns_monotonic_values(): void
    {
        // Given
        $counter = new ApcuAtomicCounter;

        // When
        $a = $counter->nextSequence('konayuki:test:k', 0, 2);
        $b = $counter->nextSequence('konayuki:test:k', 0, 2);
        $c = $counter->nextSequence('konayuki:test:k', 0, 2);

        // Then
        self::assertSame([0, 1, 2], [$a, $b, $c], 'first call returns initial (0), then increments');
    }

    #[Test]
    public function next_sequence_honors_nonzero_initial_value(): void
    {
        // Given
        $counter = new ApcuAtomicCounter;

        // When
        $a = $counter->nextSequence('konayuki:test:init', 500, 2);
        $b = $counter->nextSequence('konayuki:test:init', 500, 2);

        // Then
        self::assertSame(500, $a, 'first call returns initial 500');
        self::assertSame(501, $b, 'second call increments from 500');
    }

    #[Test]
    public function different_keys_are_independent(): void
    {
        // Given
        $counter = new ApcuAtomicCounter;

        // When
        $a = $counter->nextSequence('konayuki:test:a', 0, 2);
        $b = $counter->nextSequence('konayuki:test:b', 0, 2);

        // Then
        self::assertSame(0, $a, 'key a starts at initial');
        self::assertSame(0, $b, 'key b also starts at initial (independent)');
    }

    #[Test]
    public function wasreinitialized_true_on_fresh_apcu(): void
    {
        // Given — APCu was just cleared in setUp()
        $counter = new ApcuAtomicCounter;

        // When
        $reinit = $counter->wasReinitialized();

        // Then
        self::assertTrue($reinit, 'fresh APCu reports reinitialization');
    }

    #[Test]
    public function wasreinitialized_false_after_sentinel_set(): void
    {
        // Given
        $first = new ApcuAtomicCounter;
        $first->wasReinitialized();

        // When — second instance in same process checks (same PID → same sentinel key)
        $second = new ApcuAtomicCounter;
        $reinit = $second->wasReinitialized();

        // Then
        self::assertFalse($reinit, 'second instance in same process sees existing sentinel');
    }

    #[Test]
    public function wasreinitialized_detects_wipe_on_running_instance(): void
    {
        // Given — establish sentinel for this process
        $counter = new ApcuAtomicCounter;
        self::assertTrue($counter->wasReinitialized(), 'fresh APCu: wipe detected');
        self::assertFalse($counter->wasReinitialized(), 'sentinel established: no reinit');

        // When — simulate APCu wipe mid-instance-lifetime
        apcu_clear_cache();

        // Then — per-PID sentinel is gone; long-lived process must detect it
        self::assertTrue($counter->wasReinitialized(), 'post-wipe: reinit detected for running instance');
        self::assertFalse($counter->wasReinitialized(), 'sentinel re-established: subsequent calls return false');
    }
}
