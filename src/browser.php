<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Redis Explorer</title>
    <style>
        :root {
            color-scheme: light;
            --page: #eff3f7;
            --ink: #142638;
            --muted: #4c6177;
            --border: #d3dee8;
            --accent: #006963;
            --tint: #e6f4f1;
            --navy: #14324a;
            font: 15px/1.5 system-ui, sans-serif;
        }
        * { box-sizing: border-box }
        body { margin: 0; background: var(--page); color: var(--ink) }
        a { color: var(--accent) }
        :focus-visible { outline: 2px solid #007b74; outline-offset: 3px }
        .app-header { background: var(--navy); color: white; padding: 1.15rem clamp(1rem, 3vw, 2.5rem) }
        .app-header h1 { margin: 0; font-size: 1.3rem; letter-spacing: -.025em }
        .workspace {
            display: grid;
            grid-template-columns: minmax(18rem, 25rem) minmax(0, 1fr);
            align-items: start;
            gap: 1.25rem;
            width: min(100% - 2rem, 94rem);
            margin: 1.5rem auto;
        }
        .panel { background: white; border: 1px solid var(--border); border-radius: .8rem; min-width: 0 }
        .sidebar { overflow: hidden }
        .sidebar-head { padding: 1rem; border-bottom: 1px solid var(--border) }
        .sidebar h2, .inspector h2 { margin: 0; font-size: 1.2rem }
        .search { margin-top: .9rem }
        .search label { display: block; font-size: .85rem; font-weight: 650; margin-bottom: .35rem }
        input, button, .button { border-radius: .45rem; padding: .5rem .7rem; font: inherit }
        input { border: 1px solid #8799ad; width: 100%; min-width: 0; color: var(--ink) }
        button { border: 1px solid var(--accent); background: var(--accent); color: white; cursor: pointer }
        button:hover { background: #00524d }
        .list-head { padding: .55rem 1rem; color: var(--muted); font-size: .85rem; background: #f7f9fb }
        #key-tree { max-height: clamp(14rem, 62vh, 48rem); overflow: auto; padding: .35rem .5rem .7rem }
        .tree-list { list-style: none; margin: 0; padding: 0 }
        .tree-list .tree-list { margin-left: .65rem; padding-left: .5rem; border-left: 1px solid var(--border) }
        .tree-folder, .tree-key { padding: .3rem .5rem; border-radius: .35rem; min-width: 0 }
        .tree-folder { cursor: pointer; color: var(--navy); font-weight: 650; overflow-wrap: anywhere }
        .folder-count { float: right; font-size: .82rem; font-weight: 400; color: var(--muted); margin-left: .5rem }
        .tree-key { display: block; color: var(--ink); text-decoration: none; overflow-wrap: anywhere }
        .tree-key:hover, .tree-folder:hover { background: #f1f5f8 }
        .tree-key[aria-current] { background: var(--tint); color: var(--accent) }
        .sidebar-heading { display: flex; justify-content: space-between; align-items: center; gap: .75rem }
        .sidebar-heading button { background: white; color: var(--accent); border-color: var(--border); font-size: .85rem }
        .sidebar-heading button:hover { background: var(--tint) }
        .button { display: inline-block; text-decoration: none; border: 1px solid var(--border); color: var(--accent); font-weight: 650 }
        .button:hover { background: var(--tint) }
        .inspector { padding: clamp(1rem, 3vw, 2rem) }
        .inspector h2 { font-size: clamp(1.3rem, 2vw, 1.7rem); overflow-wrap: anywhere }
        .inspector h3 { margin: 0 0 .75rem; font-size: 1rem }
        .inspector-title { display: flex; align-items: baseline; justify-content: space-between; flex-wrap: wrap; gap: .4rem 1rem }
        .inspector p > code { overflow-wrap: anywhere }
        .summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(8.5rem, 1fr)); gap: .75rem; margin: 1.2rem 0 }
        .summary div { background: #f7f9fb; border: 1px solid var(--border); border-radius: .55rem; padding: .75rem .9rem }
        .summary dt { color: var(--muted); font-size: .85rem }
        .summary dd { margin: .25rem 0 0; font-size: 1.4rem; font-weight: 650 }
        .muted, .empty { color: var(--muted) }
        .empty { padding: 1rem; margin: 0 }
        .value { background: #f5f8fa; border: 1px solid var(--border); border-radius: .55rem; margin: 0; padding: 1rem; white-space: pre-wrap; overflow-wrap: anywhere }
        .entries-scroll { overflow-x: auto }
        .entries-table { width: 100%; border-collapse: collapse; table-layout: fixed; text-align: left }
        .entries-table-wide { min-width: 27rem }
        .entry-column-field { width: 33% }
        .entry-column-metadata { width: 24% }
        .entries-table th, .entries-table td { padding: .55rem .75rem; border-bottom: 1px solid var(--border) }
        .entries-table th { background: #f7f9fb; white-space: nowrap }
        .entry-cell { display: flex; align-items: center; gap: .5rem; min-width: 0 }
        .entry-preview { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis }
        .view-entry { flex: none; padding: .15rem .4rem; border-color: var(--border); background: white; color: var(--accent); font-size: .8rem }
        .view-entry:hover { background: var(--tint) }
        .table-actions { margin-top: 1rem }
        .entry-dialog {
            width: min(52rem, calc(100% - 2rem));
            max-height: calc(100% - 2rem);
            padding: clamp(1rem, 3vw, 1.5rem);
            border: 1px solid var(--border);
            border-radius: .8rem;
            color: var(--ink);
            box-shadow: 0 1rem 3rem #14263833;
        }
        .entry-dialog::backdrop { background: #14263899 }
        .dialog-head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: .9rem }
        .dialog-head h2 { margin: 0; font-size: 1.2rem }
        .decode-tools { display: flex; align-items: center; flex-wrap: wrap; gap: .6rem; margin-bottom: .75rem }
        .decode-tools select { max-width: 100%; padding: .35rem .55rem; border: 1px solid var(--border); border-radius: .4rem; color: var(--ink); background: white; font: inherit }
        #decode-status { color: var(--muted); font-size: .85rem }
        .entry-dialog .value { max-height: 65vh; overflow: auto }
        @media (max-width: 52rem) {
            .workspace { grid-template-columns: minmax(0, 1fr); gap: 1rem; margin-top: 1rem }
            #key-tree { max-height: 19rem }
        }
    </style>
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
