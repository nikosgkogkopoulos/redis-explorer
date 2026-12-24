(() => {
    const tree = document.getElementById('key-tree');
    const status = document.getElementById('key-status');
    const search = document.getElementById('key-search');
    const inspector = document.getElementById('inspector');
    const keys = new Map();
    const topFolders = new Set();
    const openPaths = new Set();
    const decoder = new TextDecoder('utf-8', { fatal: true, ignoreBOM: true });
    const sortNames = new Intl.Collator(undefined, { numeric: true });
    let selected = inspector.dataset.selected ? inspector.dataset.selected.slice(4) : null;
    let scanRequest;
    let detailRequest;
    let scanning = true;
    let scanFailed = false;

    function url(params = {}) {
        const target = new URL(location.pathname, location.origin);
        target.search = new URLSearchParams(params);
        return target;
    }

    function display(bytes) {
        try {
            const text = decoder.decode(Uint8Array.from(bytes, character => character.charCodeAt(0)));
            return text.replace(/[\x00-\x1f\x7f]/g, character => JSON.stringify(character).slice(1, -1));
        } catch {
            return '0x' + Array.from(bytes, character => character.charCodeAt(0).toString(16).padStart(2, '0')).join('');
        }
    }

    function folder() {
        return { folders: new Map(), keys: [], count: 0 };
    }

    function makeTree(term) {
        const root = folder();
        for (const key of keys.values()) {
            if (!key.searchName.includes(term)) {
                continue;
            }

            root.count++;
            let node = root;
            let path = '';
            for (const segment of key.folders) {
                path += segment + ':';
                if (!node.folders.has(segment)) {
                    const child = folder();
                    child.path = path;
                    child.label = display(segment) || '(empty segment)';
                    node.folders.set(segment, child);
                }
                node = node.folders.get(segment);
                node.count++;
            }
            node.keys.push(key);
        }
        return root;
    }

    function makeList(node, filtering, depth = 0) {
        const list = document.createElement('ul');
        list.className = 'tree-list';

        for (const child of [...node.folders.values()].sort((a, b) => sortNames.compare(a.label, b.label))) {
            const item = document.createElement('li');
            const details = document.createElement('details');
            const summary = document.createElement('summary');
            const count = document.createElement('span');
            summary.className = 'tree-folder';
            summary.textContent = child.label;
            count.className = 'folder-count';
            count.textContent = child.count.toLocaleString();
            summary.append(count);
            details.append(summary);
            details.open = openPaths.has(child.path) || (filtering && (depth < 2 || child.count === 1));

            function populate() {
                if (details.open && details.children.length === 1) {
                    details.append(makeList(child, filtering, depth + 1));
                }
            }

            details.addEventListener('toggle', () => {
                if (!details.isConnected) {
                    return;
                }
                if (!filtering) {
                    if (details.open) {
                        openPaths.add(child.path);
                    } else {
                        openPaths.delete(child.path);
                    }
                }
                populate();
            });
            populate();
            item.append(details);
            list.append(item);
        }

        for (const key of [...node.keys].sort((a, b) => sortNames.compare(a.label, b.label))) {
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.className = 'tree-key';
            link.textContent = key.label;
            link.title = key.fullName;
            link.href = url({ id: key.id }) + '#inspector';
            link.dataset.key = key.id;
            if (selected === key.id) {
                link.setAttribute('aria-current', 'true');
            }
            item.append(link);
            list.append(item);
        }

        return list;
    }

    function updateOverview() {
        const total = document.getElementById('total-keys');
        if (total) {
            total.textContent = keys.size.toLocaleString();
            document.getElementById('total-folders').textContent = topFolders.size.toLocaleString();
        }
    }

    function updateStatus(matches) {
        const total = keys.size.toLocaleString();
        if (scanning) {
            status.textContent = 'Loading keyspace… ' + total + ' keys found';
        } else if (scanFailed) {
            status.textContent = 'Scan interrupted after ' + total + ' keys. Refresh to retry.';
        } else if (search.value) {
            status.textContent = matches.toLocaleString() + ' of ' + total + ' keys';
        } else {
            status.textContent = total + (keys.size === 1 ? ' key' : ' keys');
        }
    }

    function renderTree() {
        const term = search.value.toLowerCase();
        const root = makeTree(term);
        const scroll = tree.scrollTop;
        if (root.count !== 0) {
            tree.replaceChildren(makeList(root, term !== ''));
        } else if (!scanning && !scanFailed) {
            const empty = document.createElement('p');
            empty.className = 'empty';
            empty.textContent = term ? 'No matching keys.' : 'This database has no keys.';
            tree.replaceChildren(empty);
        } else {
            tree.replaceChildren();
        }
        tree.scrollTop = scroll;
        updateStatus(root.count);
        updateOverview();
    }

    async function refreshKeys() {
        scanRequest?.abort();
        const request = new AbortController();
        scanRequest = request;
        keys.clear();
        topFolders.clear();
        scanning = true;
        scanFailed = false;
        renderTree();

        try {
            let cursor = '0';
            let firstKeysShown = false;
            do {
                const response = await fetch(url({ view: 'keys', cursor }), { signal: request.signal });
                if (!response.ok) {
                    throw new Error('Key scan failed.');
                }
                const data = await response.json();
                if (request.signal.aborted) {
                    return;
                }
                for (const id of data.keys) {
                    if (!keys.has(id)) {
                        const bytes = atob(id);
                        const parts = bytes.split(':');
                        const fullName = display(bytes) || '(empty key)';
                        const label = display(parts.pop()) || '(empty key)';
                        keys.set(id, { id, label, fullName, searchName: fullName.toLowerCase(), folders: parts });
                        if (parts.length) {
                            topFolders.add(parts[0]);
                        }
                        if (selected === id) {
                            let path = '';
                            for (const part of parts) {
                                path += part + ':';
                                openPaths.add(path);
                            }
                        }
                    }
                }
                cursor = data.cursor;
                if (!firstKeysShown && keys.size) {
                    firstKeysShown = true;
                    renderTree();
                } else {
                    updateStatus(0);
                    updateOverview();
                }
            } while (cursor !== '0');
        } catch {
            if (request.signal.aborted) {
                return;
            }
            scanFailed = true;
        }
        scanning = false;
        renderTree();
    }

    async function showDetails(destination) {
        detailRequest?.abort();
        const request = new AbortController();
        detailRequest = request;
        const fragment = new URL(destination);
        fragment.searchParams.set('view', 'detail');
        fragment.hash = '';
        inspector.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(fragment, { signal: request.signal });
            if (!response.ok) {
                throw new Error('Key inspection failed.');
            }
            const html = await response.text();
            if (request.signal.aborted) {
                return;
            }
            selected = destination.searchParams.get('id');
            inspector.innerHTML = html;
            history.replaceState(null, '', destination.pathname + destination.search);
            for (const link of tree.querySelectorAll('[data-key]')) {
                if (link.dataset.key === selected) {
                    link.setAttribute('aria-current', 'true');
                } else {
                    link.removeAttribute('aria-current');
                }
            }
            updateOverview();
            if (window.matchMedia('(max-width: 52rem)').matches) {
                inspector.scrollIntoView();
            }
        } catch {
            if (!request.signal.aborted) {
                inspector.querySelector('[data-detail-error]')?.remove();
                const error = document.createElement('p');
                error.dataset.detailError = '';
                error.setAttribute('role', 'alert');
                error.textContent = 'Could not load key details. Try again.';
                inspector.prepend(error);
            }
        } finally {
            if (!request.signal.aborted) {
                inspector.removeAttribute('aria-busy');
            }
        }
    }

    document.querySelector('.workspace').addEventListener('click', event => {
        const link = event.target.closest('a[data-key], a[data-detail], a[data-overview]');
        if (link && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            showDetails(new URL(link.href));
        }
    });

    search.addEventListener('input', renderTree);
    document.getElementById('refresh-keys').addEventListener('click', refreshKeys);
    refreshKeys();
})();
