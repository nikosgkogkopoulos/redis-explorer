<?php

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$url = static fn (array $params): string => $escape('?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
$label = static function (string $value): string {
    if (preg_match('//u', $value) !== 1) {
        return '0x' . bin2hex($value);
    }

    return preg_replace_callback(
        '/[\x00-\x1f\x7f]/',
        static fn (array $match): string => substr(json_encode($match[0], JSON_THROW_ON_ERROR), 1, -1),
        $value
    );
};
$ttlLabel = static fn (int $ttl): string => $ttl === -1 ? 'No expiry' : $ttl . ' s';
$isBinary = static fn (string $value): bool => preg_match('//u', $value) !== 1
    || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1;
$previewLimit = 80;
?>
<?php if ($selected === null): ?>
    <h2 id="inspector-heading">Keyspace</h2>
    <p class="muted">Open a folder or select a key to inspect it.</p>
    <dl class="summary">
        <div><dt>Keys found</dt><dd id="total-keys">0</dd></div>
        <div><dt>Top-level folders</dt><dd id="total-folders">0</dd></div>
    </dl>
<?php else: ?>
    <div class="inspector-title">
        <h2 id="inspector-heading">Key details</h2>
        <a href="<?= $url([]) ?>#inspector" data-overview>Back to overview</a>
    </div>
    <p><code><?= $escape($selected === '' ? '(empty key)' : $label($selected)) ?></code></p>

    <?php if ($detail === null): ?>
        <p class="muted">This key no longer exists.</p>
    <?php else: ?>
        <dl class="summary">
            <div><dt>Type</dt><dd><?= $escape($detail['type']) ?></dd></div>
            <div><dt>Time to live</dt><dd><?= $ttlLabel($detail['ttl']) ?></dd></div>
        </dl>
        <?php if ($detail['value'] !== null): ?>
            <h3>Value</h3>
            <?php
            $value = $detail['value'];
            $binary = $isBinary($value);
            ?>
            <?php if ($detail['truncated']): ?>
                <p class="muted">Showing the first 64 KiB.</p>
            <?php endif; ?>
            <?php if ($binary): ?>
                <p class="muted">Value shown in hexadecimal.</p>
            <?php endif; ?>
            <?php if ($value === ''): ?>
                <p class="muted">Empty string.</p>
            <?php else: ?>
                <pre class="value"><code><?= $escape($binary ? '0x' . bin2hex($value) : $value) ?></code></pre>
            <?php endif; ?>
        <?php elseif ($detail['entries'] !== null): ?>
            <?php
            [$heading, $columns, $nextLabel] = match ($detail['type']) {
                'hash' => ['Hash fields', ['Field', 'Value'], 'Next fields'],
                'list' => ['List entries', ['Index', 'Value'], 'Next entries'],
                'set' => ['Set members', ['Member'], 'Next members'],
                'zset' => ['Sorted set members', ['Member', 'Score'], 'Next members'],
                'stream' => ['Stream entries', ['Entry ID', 'Field', 'Value'], 'Next entries'],
            };
            $entries = $detail['entries'];
            ?>
            <h3 id="entries-heading"><?= $heading ?></h3>
            <?php if ($entries['rows'] === []): ?>
                <p class="muted">No entries on this page.</p>
            <?php else: ?>
                <div class="entries-scroll">
                    <table class="entries-table<?= count($columns) > 1 ? ' entries-table-wide' : '' ?>" aria-labelledby="entries-heading">
                        <colgroup>
                            <?php foreach ($columns as $column): ?>
                                <?php $width = match ($column) {
                                    'Field' => 'field',
                                    'Index', 'Score', 'Entry ID' => 'metadata',
                                    default => 'content',
                                }; ?>
                                <col class="entry-column-<?= $width ?>">
                            <?php endforeach; ?>
                        </colgroup>
                        <thead>
                            <tr>
                                <?php foreach ($columns as $column): ?>
                                    <th scope="col"><?= $column ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($entries['rows'] as $row): ?>
                                <tr>
                                    <?php foreach ($row as $index => $cell): ?>
                                        <?php
                                        $column = $columns[$index];
                                        $canExpand = in_array($column, ['Field', 'Value', 'Member'], true) && $cell !== '';
                                        $fullText = $isBinary($cell) ? '0x' . bin2hex($cell) : $cell;
                                        $inline = $cell === '' ? '(empty)' : $label($fullText);
                                        preg_match('/\A.{0,' . $previewLimit . '}/us', $inline, $prefix);
                                        $preview = $prefix[0] === $inline ? $inline : $prefix[0] . '…';
                                        ?>
                                        <td>
                                            <div class="entry-cell">
                                                <code class="entry-preview"><?= $escape($preview) ?></code>
                                                <?php if ($canExpand): ?>
                                                    <button type="button" class="view-entry" aria-haspopup="dialog"
                                                        aria-label="View full <?= strtolower($column) ?>" data-view-entry="<?= $column ?>">View</button>
                                                    <template><?= $escape($fullText) ?></template>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <?php if ($entries['next'] !== null): ?>
                <div class="table-actions">
                    <a class="button" href="<?= $url(['id' => base64_encode($selected), 'entries' => $entries['next']]) ?>#inspector" data-detail><?= $nextLabel ?></a>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <p class="muted">Value previews are unavailable for this Redis type.</p>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
