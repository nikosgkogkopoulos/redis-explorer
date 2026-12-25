<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Redis Explorer</title>
    <link rel="stylesheet" href="/css/base.css">
    <link rel="stylesheet" href="/css/layout.css">
    <link rel="stylesheet" href="/css/keyspace.css">
    <link rel="stylesheet" href="/css/inspector.css">
    <link rel="stylesheet" href="/css/dialog.css">
    <link rel="stylesheet" href="/css/responsive.css">
</head>
<body>
<header class="app-header"><h1>Redis Explorer</h1></header>
<main class="workspace">
    <aside class="panel sidebar" aria-labelledby="keys-heading">
        <div class="sidebar-head">
            <div class="sidebar-heading">
                <h2 id="keys-heading">Keyspace</h2>
                <button type="button" id="refresh-keys">Refresh</button>
            </div>
            <div class="search">
                <label for="key-search">Find a key</label>
                <input type="search" id="key-search" placeholder="Search by name" spellcheck="false">
            </div>
        </div>
        <div class="list-head" id="key-status" role="status">Loading keys…</div>
        <nav id="key-tree" aria-label="Redis keys"></nav>
        <noscript><p class="empty">Enable JavaScript to browse the keyspace.</p></noscript>
    </aside>

    <section class="panel inspector" id="inspector" aria-labelledby="inspector-heading"
        data-selected="<?= $selected === null ? '' : 'key:' . base64_encode($selected) ?>">
        <?php require __DIR__ . '/inspector.php'; ?>
    </section>
</main>
<dialog class="entry-dialog" id="entry-dialog" aria-labelledby="entry-dialog-heading">
    <div class="dialog-head">
        <h2 id="entry-dialog-heading"></h2>
        <form method="dialog"><button autofocus>Close</button></form>
    </div>
    <div class="decode-tools" id="decode-tools" hidden>
        <label for="decode-format">Interpret bytes</label>
        <select id="decode-format">
            <option value="text">Text</option>
            <option value="hex">Hex</option>
            <option value="json">JSON</option>
            <option value="binary">Binary</option>
            <option value="msgpack">MessagePack</option>
            <option value="phpserialize">PHP serialize</option>
            <option value="javaserialize">Java serialize</option>
            <option value="pickle">Pickle</option>
            <option value="brotli">Brotli</option>
            <option value="gzip">Gzip</option>
            <option value="deflate-raw">Deflate raw</option>
            <option value="deflate" selected>Deflate</option>
        </select>
        <span id="decode-status" role="status"></span>
    </div>
    <pre class="value" tabindex="0"><code id="entry-dialog-text"></code></pre>
</dialog>
<script><?php require __DIR__ . '/navigator.js'; ?></script>
</body>
</html>
