<?php

declare(strict_types=1);

namespace Gkonik\RedisExplorer;

use InvalidArgumentException;

final class BrowserPage
{
    public function __construct(private KeyBrowser $browser, private ?ValueDecoder $decoder = null)
    {
    }

    public function render(array $query): string
    {
        $view = $query['view'] ?? null;
        if ($view === 'keys') {
            $cursor = is_string($query['cursor'] ?? null) ? $query['cursor'] : '0';
            $page = $this->browser->scanNames($cursor);

            return json_encode([
                'cursor' => $page['cursor'],
                'keys' => array_map('base64_encode', $page['items']),
            ], JSON_THROW_ON_ERROR);
        }

        $selected = is_string($query['key'] ?? null) ? $query['key'] : null;
        if (is_string($query['id'] ?? null)) {
            $selected = base64_decode($query['id'], true);
            if ($selected === false) {
                throw new InvalidArgumentException('Invalid Redis key identifier.');
            }
        }
        $entriesCursor = $query['entries'] ?? $query['members'] ?? '0';
        $detail = $selected === null ? null : $this->browser->inspect(
            $selected,
            is_string($entriesCursor) ? $entriesCursor : '0'
        );

        ob_start();
        require __DIR__ . ($view === 'detail' ? '/inspector.php' : '/browser.php');

        return (string) ob_get_clean();
    }

    public function contentType(array $query): string
    {
        return in_array($query['view'] ?? null, ['keys', 'decode'], true)
            ? 'application/json'
            : 'text/html; charset=UTF-8';
    }

    public function decode(array $input): array
    {
        if ($this->decoder === null || !is_array($input['value'] ?? null) || !is_string($input['format'] ?? null)) {
            throw new InvalidArgumentException('Invalid value decoding request.');
        }

        $bytes = '';
        foreach ($input['value'] as $byte) {
            if (!is_int($byte) || $byte < 0 || $byte > 255) {
                throw new InvalidArgumentException('Invalid value bytes.');
            }
            $bytes .= chr($byte);
        }

        return $this->decoder->decode($bytes, $input['format']);
    }
}
