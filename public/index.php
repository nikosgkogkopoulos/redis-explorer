<?php

declare(strict_types=1);

use Gkonik\RedisExplorer\BrowserPage;
use Gkonik\RedisExplorer\KeyBrowser;

require dirname(__DIR__) . '/vendor/autoload.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');

if (!extension_loaded('redis')) {
    http_response_code(500);
    exit('The standalone browser requires the PhpRedis extension.');
}

try {
    $redis = new Redis();
    $host = getenv('REDIS_HOST') ?: '127.0.0.1';
    $port = (int) (getenv('REDIS_PORT') ?: '6379');
    $database = (int) (getenv('REDIS_DATABASE') ?: '0');

    if (!$redis->connect($host, $port, 2.0) || !$redis->select($database)) {
        throw new RuntimeException('Unable to connect to the configured Redis database.');
    }

    $redis->setOption(Redis::OPT_REPLY_LITERAL, true);
    $browser = new KeyBrowser(static fn (array $command) => $redis->rawCommand(...$command));
    $page = new BrowserPage($browser);
    $body = $page->render($_GET);
    header('Content-Type: ' . $page->contentType($_GET));
    echo $body;
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    echo 'Invalid Redis cursor or key identifier.';
} catch (RedisException | RuntimeException $exception) {
    http_response_code(503);
    echo 'Unable to browse the configured Redis database.';
}
