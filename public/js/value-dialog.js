export function connectValueDialog() {
    const inspector = document.getElementById('inspector');
    const entryDialog = document.getElementById('entry-dialog');
    const decoder = new TextDecoder('utf-8', { fatal: true, ignoreBOM: true });
    const decodeTools = document.getElementById('decode-tools');
    const decodeFormat = document.getElementById('decode-format');
    const decodeStatus = document.getElementById('decode-status');
    const dialogText = document.getElementById('entry-dialog-text');
    const decodeLimit = 2 * 1024 * 1024;
    let originalText = '';
    let dialogVersion = 0;

    function decodeUrl() {
        const target = new URL(location.pathname, location.origin);
        target.search = new URLSearchParams({ view: 'decode' });

        return target;
    }

    function readableText(bytes) {
        try {
            const text = decoder.decode(bytes);
            return /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(text) ? null : text;
        } catch {
            return null;
        }
    }

    async function inflateText(bytes, format) {
        const stream = new Blob([bytes]).stream().pipeThrough(new DecompressionStream(format));
        const reader = stream.getReader();
        const chunks = [];
        let size = 0;
        while (true) {
            const { done, value } = await reader.read();
            if (done) break;
            size += value.length;
            if (size > decodeLimit) {
                await reader.cancel();
                throw new RangeError();
            }
            chunks.push(value);
        }
        return readableText(await new Blob(chunks).arrayBuffer());
    }

    async function decodeCurrentValue() {
        const hex = originalText.replace(/^0x/i, '');
        if (hex.length > 2 * decodeLimit) {
            decodeStatus.textContent = 'Decoding is limited to 2 MiB.';
            return;
        }
        const version = dialogVersion;
        const bytes = new Uint8Array(hex.length / 2);
        for (let i = 0; i < bytes.length; i++) {
            bytes[i] = parseInt(hex.slice(i * 2, i * 2 + 2), 16);
        }
        decodeStatus.textContent = 'Decoding…';
        try {
            const response = await fetch(decodeUrl(), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ value: Array.from(bytes), format: decodeFormat.value })
            });
            const result = await response.json();
            if (!response.ok) {
                throw new Error(result.error || 'Could not decode value.');
            }
            if (version !== dialogVersion) return;
            dialogText.textContent = result.value;
            decodeStatus.textContent = result.format;
        } catch (error) {
            if (version !== dialogVersion) return;
            decodeStatus.textContent = error.message || 'Could not decode with this format.';
        }
    }

    decodeFormat.addEventListener('change', decodeCurrentValue);

    inspector.addEventListener('click', event => {
        const button = event.target.closest('[data-view-entry]');
        if (button) {
            document.getElementById('entry-dialog-heading').textContent = button.dataset.viewEntry;
            const text = document.getElementById('entry-dialog-text');
            originalText = button.nextElementSibling.content.textContent;
            text.textContent = originalText;
            dialogVersion++;
            decodeStatus.textContent = '';
            decodeFormat.value = 'deflate';
            decodeTools.hidden = !/^(?:0x)?(?:[0-9a-f]{2})+$/i.test(originalText);
            text.parentElement.scrollTop = 0;
            entryDialog.showModal();
            if (!decodeTools.hidden) {
                decodeCurrentValue();
            }
        }
    });

}
