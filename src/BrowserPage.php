<?php

declare(strict_types=1);

namespace Gkonik\RedisExplorer;

final class BrowserPage
{
    public function __construct(private KeyBrowser $browser)
    {
    }

    public function render(array $query): string
    {
        $pattern = is_string($query['pattern'] ?? null) ? $query['pattern'] : '*';
        $cursor = is_string($query['cursor'] ?? null) ? $query['cursor'] : '0';
        $page = $this->browser->scan($pattern, $cursor);

        ob_start();
        require __DIR__ . '/browser.php';

        return (string) ob_get_clean();
    }
}
