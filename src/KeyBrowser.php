<?php

declare(strict_types=1);

namespace Gkonik\RedisExplorer;

use Closure;
use InvalidArgumentException;
use RuntimeException;

final class KeyBrowser
{
    private const PAGE_SIZE = 50;

    private Closure $command;

    /**
     * The callable sends a list of Redis command arguments and returns the raw reply.
     * It must throw if the command fails.
     */
    public function __construct(callable $command)
    {
        $this->command = Closure::fromCallable($command);
    }

    /**
     * @return array{cursor: string, keys: list<array{name: string, type: string, ttl: int}>}
     */
    public function scan(string $pattern = '*', string $cursor = '0'): array
    {
        $page = $this->scanPage($cursor, ['SCAN', $cursor, 'MATCH', $pattern, 'COUNT', '100']);
        $keys = [];
        foreach (array_unique($page['items'], SORT_STRING) as $name) {
            $key = $this->metadata($name);
            if ($key !== null) {
                $keys[] = $key;
            }
        }

        return ['cursor' => $page['cursor'], 'keys' => $keys];
    }

    /**
     * @return array{cursor: string, items: list<string>}
     */
    public function scanNames(string $cursor = '0'): array
    {
        $page = $this->scanPage($cursor, ['SCAN', $cursor, 'COUNT', '500']);
        $page['items'] = array_values(array_unique($page['items'], SORT_STRING));

        return $page;
    }

    /**
     * @return array{name: string, type: string, ttl: int, value: string|null, truncated: bool, entries: array{next: string|null, rows: list<list<string>>}|null}|null
     */
    public function inspect(string $name, string $entriesCursor = '0'): ?array
    {
        $key = $this->metadata($name);
        if ($key === null) {
            return null;
        }

        $value = null;
        $truncated = false;
        if ($key['type'] === 'string') {
            $previewBytes = 65536;
            $reply = ($this->command)(['GETRANGE', $name, '0', (string) $previewBytes]);
            if (!is_string($reply)) {
                throw new RuntimeException('Unexpected Redis string reply.');
            }
            $truncated = strlen($reply) > $previewBytes;
            $value = substr($reply, 0, $previewBytes);
        }

        $entries = match ($key['type']) {
            'hash', 'set' => $this->scanEntries($key['type'], $name, $entriesCursor),
            'list', 'zset' => $this->rangeEntries($key['type'], $name, $entriesCursor),
            'stream' => $this->streamEntries($name, $entriesCursor),
            default => null,
        };

        return $key + ['value' => $value, 'truncated' => $truncated, 'entries' => $entries];
    }

    /**
     * @return array{next: string|null, rows: list<list<string>>}
     */
    private function scanEntries(string $type, string $name, string $cursor): array
    {
        $command = $type === 'hash' ? 'HSCAN' : 'SSCAN';
        $page = $this->scanPage($cursor, [$command, $name, $cursor, 'COUNT', (string) self::PAGE_SIZE]);
        $rows = $type === 'hash'
            ? $this->pairs($page['items'])
            : array_map(static fn (string $member): array => [$member], array_values(array_unique($page['items'])));

        return ['next' => $page['cursor'] === '0' ? null : $page['cursor'], 'rows' => $rows];
    }

    /**
     * @return array{next: string|null, rows: list<list<string>>}
     */
    private function rangeEntries(string $type, string $name, string $cursor): array
    {
        $start = (int) $cursor;
        if ($start < 0 || (string) $start !== $cursor || $start > PHP_INT_MAX - self::PAGE_SIZE) {
            throw new InvalidArgumentException('Invalid Redis range offset.');
        }

        $range = [$name, $cursor, (string) ($start + self::PAGE_SIZE)];
        $command = $type === 'list' ? ['LRANGE', ...$range] : ['ZRANGE', ...$range, 'WITHSCORES'];
        $reply = ($this->command)($command);
        if (!is_array($reply)) {
            throw new RuntimeException('Unexpected Redis range reply.');
        }

        $rows = $type === 'list'
            ? array_map(static fn (int $index, string $value): array => [(string) ($start + $index), $value], array_keys($reply), $reply)
            : $this->pairs($reply);

        return [
            'next' => count($rows) > self::PAGE_SIZE ? (string) ($start + self::PAGE_SIZE) : null,
            'rows' => array_slice($rows, 0, self::PAGE_SIZE),
        ];
    }

    /**
     * @return array{next: string|null, rows: list<list<string>>}
     */
    private function streamEntries(string $name, string $cursor): array
    {
        if ($cursor !== '0') {
            $parts = explode('-', $cursor, 2);
            if (count($parts) !== 2) {
                throw new InvalidArgumentException('Invalid Redis stream entry ID.');
            }
            $this->validateCursor($parts[0]);
            $this->validateCursor($parts[1]);
        }

        // An inclusive start works on older Redis versions. Read past it and skip only the matching ID.
        $start = $cursor === '0' ? '-' : $cursor;
        $limit = self::PAGE_SIZE + ($cursor === '0' ? 1 : 2);
        $reply = ($this->command)(['XRANGE', $name, $start, '+', 'COUNT', (string) $limit]);
        if (!is_array($reply)) {
            throw new RuntimeException('Unexpected Redis stream reply.');
        }
        if (($reply[0][0] ?? null) === $cursor) {
            array_shift($reply);
        }

        $rows = [];
        foreach (array_slice($reply, 0, self::PAGE_SIZE) as [$id, $fields]) {
            foreach ($this->pairs($fields) as [$field, $value]) {
                $rows[] = [$id, $field, $value];
            }
        }

        return [
            'next' => count($reply) > self::PAGE_SIZE ? $reply[self::PAGE_SIZE - 1][0] : null,
            'rows' => $rows,
        ];
    }

    /**
     * @return list<array{string, string}>
     */
    private function pairs(array $items): array
    {
        if (count($items) % 2 !== 0) {
            throw new RuntimeException('Unexpected Redis field/value reply.');
        }

        return array_chunk($items, 2);
    }

    /**
     * @return array{name: string, type: string, ttl: int}|null
     */
    private function metadata(string $name): ?array
    {
        $type = ($this->command)(['TYPE', $name]);
        if ($type === 'none') {
            return null;
        }

        $ttl = ($this->command)(['TTL', $name]);
        if ($ttl === -2) {
            return null;
        }
        if (!is_string($type) || !is_int($ttl)) {
            throw new RuntimeException('Unexpected Redis key metadata.');
        }

        return ['name' => $name, 'type' => $type, 'ttl' => $ttl];
    }

    /**
     * @return array{cursor: string, items: list<string>}
     */
    private function scanPage(string $cursor, array $command): array
    {
        $this->validateCursor($cursor);
        $reply = ($this->command)($command);
        if (!is_array($reply) || !is_string($reply[0] ?? null) || !is_array($reply[1] ?? null)) {
            throw new RuntimeException('Unexpected Redis scan reply.');
        }

        return ['cursor' => $reply[0], 'items' => $reply[1]];
    }

    private function validateCursor(string $cursor): void
    {
        if (preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/', $cursor) !== 1
            || (strlen($cursor) === 20 && strcmp($cursor, '18446744073709551615') > 0)) {
            throw new InvalidArgumentException('Invalid Redis cursor.');
        }
    }
}
