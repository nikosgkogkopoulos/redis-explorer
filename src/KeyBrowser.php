<?php

declare(strict_types=1);

namespace Gkonik\RedisExplorer;

use Closure;
use InvalidArgumentException;
use RuntimeException;

final class KeyBrowser
{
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
        if (preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/', $cursor) !== 1
            || (strlen($cursor) === 20 && strcmp($cursor, '18446744073709551615') > 0)) {
            throw new InvalidArgumentException('Invalid Redis cursor.');
        }

        $reply = ($this->command)(['SCAN', $cursor, 'MATCH', $pattern, 'COUNT', '100']);
        if (!is_array($reply) || !is_string($reply[0] ?? null) || !is_array($reply[1] ?? null)) {
            throw new RuntimeException('Unexpected Redis SCAN reply.');
        }

        $keys = [];
        foreach (array_unique($reply[1], SORT_STRING) as $name) {
            $type = ($this->command)(['TYPE', $name]);
            if ($type === 'none') {
                continue;
            }

            $ttl = ($this->command)(['TTL', $name]);
            if ($ttl === -2) {
                continue;
            }
            if (!is_string($type) || !is_int($ttl)) {
                throw new RuntimeException('Unexpected Redis key metadata.');
            }

            $keys[] = ['name' => $name, 'type' => $type, 'ttl' => $ttl];
        }

        return ['cursor' => $reply[0], 'keys' => $keys];
    }
}
