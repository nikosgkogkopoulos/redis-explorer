# Redis Explorer

Redis Explorer is a PHP package for browsing and editing Redis data. Laravel is the first integration. The same browser UI and PHP core will also power a standalone dashboard, and other PHP applications can use the core directly.

## First milestone

- Browse Redis keys by pattern using `SCAN`.
- Inspect a key's type, value, and time to live (TTL).
- Edit string values.
- Open the same key browser inside Laravel and through a standalone entry point.

The package is in development. Its Composer name is `gkonik/redis-explorer` and its PHP namespace is `Gkonik\RedisExplorer`.

## Read-only browser

The browser scans one page at a time and shows each key's Redis type and TTL in seconds. Use a pattern such as `cache:*` to narrow the results. Follow **Next page** while it is available, even when the current page is empty.

### Standalone

Prerequisites

- PHP 8.0 or later and Composer.
- The [PhpRedis extension](https://github.com/phpredis/phpredis) enabled for the PHP CLI that will run the dashboard. Verify it with `php --ri redis`.
- A running Redis server that accepts unauthenticated local connections.

On Ubuntu with the PHP 8.4 packages available, install and verify the extension with:

```sh
sudo apt install php8.4-redis
php8.4 --ri redis
```

From the project directory, start the dashboard using the PHP executable that has PhpRedis enabled.

```sh
composer install
REDIS_HOST=127.0.0.1 REDIS_PORT=6379 REDIS_DATABASE=0 php -S 127.0.0.1:8080 -t public
```

Open [http://127.0.0.1:8080](http://127.0.0.1:8080).

### Laravel

Once this package is available through the application's Composer autoloader, add the following route to `routes/web.php`. The example uses a dedicated PhpRedis connection named `explorer` and an application-defined `browse-redis` authorization gate.

```php
use Gkonik\RedisExplorer\BrowserPage;
use Gkonik\RedisExplorer\KeyBrowser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

Route::get('/redis-explorer', function (Request $request) {
    $client = Redis::connection('explorer')->client();
    $client->setOption(\Redis::OPT_REPLY_LITERAL, true);
    $browser = new KeyBrowser(static fn (array $command) => $client->rawCommand(...$command));
    parse_str((string) $request->server('QUERY_STRING', ''), $query);

    try {
        $html = (new BrowserPage($browser))->render($query);
    } catch (\InvalidArgumentException $exception) {
        abort(400, 'Invalid Redis cursor.');
    }

    return response($html, 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-store',
    ]);
})->middleware('can:browse-redis');
```

Use a connection to a single Redis instance. The browser displays stored key names for the selected database, including any prefixes applied when keys were written. Other PHP applications can use `KeyBrowser::scan()` directly by supplying a callable that sends Redis commands and returns their raw replies.
