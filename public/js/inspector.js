export function connectInspector(keyspace) {
    const tree = document.getElementById('key-tree');
    const inspector = document.getElementById('inspector');
    let selected = inspector.dataset.selected ? inspector.dataset.selected.slice(4) : null;
    let detailRequest;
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
            keyspace.setSelected(selected);
            inspector.innerHTML = html;
            history.replaceState(null, '', destination.pathname + destination.search);
            for (const link of tree.querySelectorAll('[data-key]')) {
                if (link.dataset.key === selected) {
                    link.setAttribute('aria-current', 'true');
                } else {
                    link.removeAttribute('aria-current');
                }
            }
            keyspace.updateOverview();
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

}
