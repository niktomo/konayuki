<?php

declare(strict_types=1);

namespace Konayuki\File;

use Konayuki\AtomicCounter;

/**
 * File-based atomic counter — for environments without APCu, or where APCu is reserved
 * for other consumers. Slower than ApcuAtomicCounter (~100×) but offers identical
 * correctness guarantees on a single host via flock.
 *
 * All counter state lives in one JSON file, serialized via flock(LOCK_EX). Suitable
 * for low-throughput services or as a non-APCu deployment option.
 */
final readonly class FileAtomicCounter implements AtomicCounter
{
    private string $sentinelKey;

    public function __construct(public string $stateFile)
    {
        $dir = dirname($stateFile);
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException("Cannot create state directory: {$dir}");
        }
        $this->sentinelKey = sprintf('__konayuki_alive__%d__', getmypid());
    }

    #[\Override]
    public function nextSequence(string $key, int $initialValue, int $ttlSeconds): int
    {
        $fp = $this->openExclusive();
        try {
            $data = $this->readData($fp);
            $now = time();
            $this->garbageCollect($data, $now);

            if (isset($data[$key])) {
                $next = (int) $data[$key][0] + 1;
            } else {
                $next = $initialValue;
            }
            $data[$key] = [$next, $now + max(1, $ttlSeconds)];

            $this->writeData($fp, $data);

            return $next;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    #[\Override]
    public function wasReinitialized(): bool
    {
        $fp = $this->openExclusive();
        try {
            $data = $this->readData($fp);
            $this->garbageCollect($data, time());

            if (isset($data[$this->sentinelKey])) {
                return false;
            }
            $data[$this->sentinelKey] = [1, time() + 86400 * 365];
            $this->writeData($fp, $data);

            return true;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /**
     * @return resource
     */
    private function openExclusive()
    {
        $fp = @fopen($this->stateFile, 'c+b');
        if ($fp === false) {
            throw new \RuntimeException("Cannot open state file: {$this->stateFile}");
        }
        if (! flock($fp, LOCK_EX)) {
            fclose($fp);
            throw new \RuntimeException("Cannot acquire lock on: {$this->stateFile}");
        }

        return $fp;
    }

    /**
     * Reads and validates each entry — disk content is untrusted JSON, so
     * malformed rows are silently dropped (consistent with the GC contract).
     *
     * @param  resource  $fp
     * @return array<string, array{0:int,1:int}>
     */
    private function readData($fp): array
    {
        rewind($fp);
        $raw = stream_get_contents($fp);
        if ($raw === false || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [];
        }
        $result = [];
        foreach ($decoded as $k => $entry) {
            if (! is_string($k) || ! is_array($entry)) {
                continue;
            }
            if (! isset($entry[0], $entry[1]) || ! is_int($entry[0]) || ! is_int($entry[1])) {
                continue;
            }
            $result[$k] = [$entry[0], $entry[1]];
        }

        return $result;
    }

    /**
     * @param  resource  $fp
     * @param  array<string, array{0:int,1:int}>  $data
     */
    private function writeData($fp, array $data): void
    {
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($data, JSON_THROW_ON_ERROR));
        fflush($fp);
    }

    /**
     * @param  array<string, array{0:int,1:int}>  $data
     */
    private function garbageCollect(array &$data, int $now): void
    {
        foreach ($data as $k => $entry) {
            if ($entry[1] < $now) {
                unset($data[$k]);
            }
        }
    }
}
