<?php

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$nextQuery = http_build_query(['pattern' => $pattern, 'cursor' => $page['cursor']], '', '&', PHP_QUERY_RFC3986);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Redis Explorer</title>
    <style>
        * { box-sizing: border-box }
        body { margin: 0; background: #f5f7fa; color: #172338; font: 16px/1.5 system-ui, sans-serif }
        main { width: min(100% - 2rem, 64rem); margin: 3rem auto }
        h1 { font-size: 2rem; margin: 0 0 1.5rem }
        label { display: block; font-weight: 600; margin-bottom: .4rem }
        .controls { display: flex; gap: .5rem; flex-wrap: wrap }
        input, button, .next { border-radius: .4rem; padding: .55rem .8rem; font: inherit }
        input { border: 1px solid #68798f; flex: 1 1 12rem; min-width: 0 }
        button, .next { background: #234976; border: 1px solid #234976; color: white; cursor: pointer }
        .results { margin: 1.5rem 0 1rem; background: white; border: 1px solid #d5deea; border-radius: .5rem; overflow-x: auto }
        table { width: 100%; border-collapse: collapse; text-align: left }
        th, td { padding: .65rem .85rem; vertical-align: top }
        th { background: #eaf0f7 }
        td { border-top: 1px solid #d5deea }
        td:first-child { width: 100%; overflow-wrap: anywhere }
        td:last-child, th:last-child { white-space: nowrap }
        .empty { margin: 0; padding: .85rem }
        .next { display: inline-block; text-decoration: none }
    </style>
</head>
<body>
<main>
    <h1>Redis Explorer</h1>
    <form method="get">
        <label for="pattern">Key pattern</label>
        <div class="controls">
            <input id="pattern" name="pattern" value="<?= $escape($pattern) ?>" spellcheck="false">
            <button type="submit">Scan keys</button>
        </div>
    </form>

    <div class="results">
        <?php if ($page['keys'] === []): ?>
            <p class="empty"><?= $page['cursor'] === '0' && $cursor === '0'
                ? 'No matching keys.' : 'No matching keys on this page.' ?></p>
        <?php else: ?>
            <table aria-label="Redis keys">
                <thead>
                    <tr><th scope="col">Key</th><th scope="col">Type</th><th scope="col">TTL</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($page['keys'] as $key): ?>
                        <?php $name = json_encode($key['name'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
                        <tr>
                            <td><code><?= $escape($name === false ? '0x' . bin2hex($key['name']) : $name) ?></code></td>
                            <td><?= $escape($key['type']) ?></td>
                            <td><?= $key['ttl'] === -1 ? 'No expiry' : $key['ttl'] . ' s' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <?php if ($page['cursor'] !== '0'): ?>
        <a class="next" href="?<?= $escape($nextQuery) ?>">Next page</a>
    <?php endif; ?>
</main>
</body>
</html>
