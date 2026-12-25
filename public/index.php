<?php

declare(strict_types=1);

use Gkonik\RedisExplorer\BrowserPage;
use Gkonik\RedisExplorer\KeyBrowser;
use Gkonik\RedisExplorer\ValueDecoder;

require dirname(__DIR__) . '/vendor/autoload.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');

if (($_GET['view'] ?? null) === 'decode') {
    try {
        $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        $result = (new ValueDecoder())->decodeInput($input);
        header('Content-Type: application/json');
        echo json_encode($result, JSON_THROW_ON_ERROR);
    } catch (InvalidArgumentException | JsonException $exception) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['error' => $exception->getMessage()]);
    } catch (RuntimeException $exception) {
        http_response_code(422);
        header('Content-Type: application/json');
        echo json_encode(['error' => $exception->getMessage()]);
    }
    exit;
}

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
    $page = new BrowserPage($browser, new ValueDecoder());
    $body = $page->render($_GET);
    header('Content-Type: ' . $page->contentType($_GET));
    echo $body;
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    if (($_GET['view'] ?? null) === 'decode') {
        header('Content-Type: application/json');
        echo json_encode(['error' => $exception->getMessage()]);
    } else {
        echo 'Invalid Redis cursor or key identifier.';
    }
} catch (RuntimeException $exception) {
    if (($_GET['view'] ?? null) === 'decode') {
        http_response_code(422);
        header('Content-Type: application/json');
        echo json_encode(['error' => $exception->getMessage()]);
        exit;
    }
    http_response_code(503);
    echo 'Unable to browse the configured Redis database.';
} catch (RedisException | RuntimeException $exception) {
    http_response_code(503);
    echo 'Unable to browse the configured Redis database.';
}
