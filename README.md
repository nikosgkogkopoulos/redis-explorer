# Redis Explorer

Redis Explorer is a PHP package for browsing and editing Redis data. Laravel is the first integration. The same browser UI and PHP core will also power a standalone dashboard, and other PHP applications can use the core directly.

## First milestone

- Browse Redis keys by pattern using `SCAN`.
- Inspect a key's type, value, and time to live (TTL).
- Edit string values.
- Open the same key browser inside Laravel and through a standalone entry point.

The package is in development. Its Composer name is `gkonik/redis-explorer` and its PHP namespace is `Gkonik\RedisExplorer`.

## Read-only browser

The keyspace navigator automatically scans the connected database in the background. Keys such as `cache:games:slots` appear in expandable `cache` and `games` folders. **Find a key** filters by literal text anywhere in the full key name. Use **Refresh** to scan again if keys have been added or expired.

Select a key to see its type and TTL beside the tree. String previews show up to 64 KiB. Hashes show fields and values, lists show indices and values, sets show members, sorted sets show members and scores, and streams show entry IDs with their fields and values. Use the next-page link to browse longer collections. The navigator uses JavaScript to load keys and update the detail panel.

Collection cells show up to 80 characters inline. Use **View** beside a field, member, or value to open the full text.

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

    $page = new BrowserPage($browser);
    try {
        $body = $page->render($query);
    } catch (\InvalidArgumentException $exception) {
        abort(400, 'Invalid Redis cursor or key identifier.');
    }

    return response($body, 200, [
        'Content-Type' => $page->contentType($query),
        'Cache-Control' => 'no-store',
    ]);
})->middleware('can:browse-redis');
```

Use a connection to a single Redis instance. The browser displays stored key names for the selected database, including any prefixes applied when keys were written. Other PHP applications can use `KeyBrowser::scan()` directly by supplying a callable that sends Redis commands and returns their raw replies.
