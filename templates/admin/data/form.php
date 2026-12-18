<?php use App\Core\{View, Format, Csrf};
use App\Cms\Datasets;
$d = $item;
$n = fn($v) => $v === null ? '' : str_replace('.', ',', (string) (float) $v);
$sel = fn($a, $b) => (string) $a === (string) $b ? 'selected' : '';
$temp = $d['kind'] === 'temperature'; ?>
<div class="page-head">
    <h1><?= View::e($d['name']) ?></h1>
    <a class="btn btn-secondary" href="<?= View::e($base) ?>data/">Back to Data</a>
</div>
<p class="muted"><?= View::e(Datasets::COLLECTIONS[$d['collection']] ?? $d['collection']) ?> · <?= View::e($d['section']) ?> · in content <code>{{data:<?= View::e($d['dkey']) ?>}}</code>
    · last update <?= View::e(Format::date($d['updated_at'], true)) ?></p>

<?php if ($d['last_error'] !== ''): ?><div class="alert-warn">The last automatic update failed: <?= View::e($d['last_error']) ?>. The page keeps the value below.</div><?php endif; ?>
<form method="post" action="<?= View::e($base) ?>data/<?= (int) $d['id'] ?>/save" class="card settings-form">
    <?= Csrf::field() ?>
    <label class="field"><span>Updates</span>
        <select name="update_mode">
            <option value="auto" <?= $sel($d['update_mode'], 'auto') ?>>Automatically (every 6 hours)</option>
            <option value="manual" <?= $sel($d['update_mode'], 'manual') ?>>By hand</option>
        </select>
        <p class="help">While updates are automatic, values you type here are replaced at the next update. Choose "By hand" to keep your own values.</p></label>
    <h2>Value</h2>
    <div class="grid-2">
        <label class="field"><span>Value</span><input type="text" name="value" value="<?= View::e($n($d['value'])) ?>" inputmode="decimal" required>
            <p class="help">Comma for decimals, e.g. 36,4 or -0,14.</p></label>
        <label class="field"><span>Previous value ("prejšnji teden")</span><input type="text" name="prev_value" value="<?= View::e($n($d['prev_value'])) ?>" inputmode="decimal"></label>
    </div>
    <div class="grid-2">
        <label class="field"><span>Data date</span><input type="date" name="data_date" value="<?= View::e((string) $d['data_date']) ?>">
            <p class="help">The day the figure refers to (for a monthly or quarterly figure: the last day of the period). Decides whether it is stale.</p></label>
        <?php if ($temp): ?>
        <div class="field"><span>Zone</span><p class="help">Set by the value: green under 45, amber 45 to 74, red 75 or more.</p></div>
        <?php else: ?>
        <label class="field"><span>Zone</span>
            <select name="zone">
                <option value="">- None -</option>
                <?php foreach (Datasets::ZONES as $z => [$label]): ?><option value="<?= $z ?>" <?= $sel($d['zone'], $z) ?>><?= View::e($label) ?></option><?php endforeach; ?>
            </select>
            <p class="help">By the rules in "Razvrstitev" on the page.</p></label>
        <?php endif; ?>
    </div>
    <label class="field"><span><?= $temp ? 'Label (under the gauge)' : 'Context line (under the value)' ?></span><input type="text" name="note" value="<?= View::e($d['note']) ?>" maxlength="500"></label>

    <h2>Source</h2>
    <label class="field"><span>Date label in the sources</span><input type="text" name="date_label" value="<?= View::e($d['date_label']) ?>" maxlength="255" placeholder="Datum podatka: <?= View::e(Datasets::longDate($d['data_date'] ?: date('Y-m-d'))) ?>">
        <p class="help">Leave empty for "Datum podatka: &lt;data date&gt;". Use it for periods, e.g. "Obdobje podatkov: 2. četrtletje 2026".</p></label>
    <label class="field"><span>Sources (HTML links)</span><textarea name="sources" rows="3" class="mono"><?= View::e($d['sources']) ?></textarea></label>

    <h2>Display</h2>
    <div class="grid-2">
        <label class="field"><span>Name</span><input type="text" name="name" value="<?= View::e($d['name']) ?>" maxlength="190" required></label>
        <label class="field"><span>Unit</span><input type="text" name="unit" value="<?= View::e($d['unit']) ?>" maxlength="40"></label>
    </div>
    <div class="grid-2">
        <label class="field"><span>Decimals</span><input type="number" name="decimals" value="<?= (int) $d['decimals'] ?>" min="0" max="6"></label>
        <label class="field"><span>Published</span>
            <select name="frequency">
                <?php foreach (Datasets::FREQUENCIES as $f => [$label, $days]): ?><option value="<?= $f ?>" <?= $sel($d['frequency'], $f) ?>><?= View::e($label) ?> (stale after <?= $days ?> days)</option><?php endforeach; ?>
            </select></label>
    </div>
    <label class="check"><input type="checkbox" name="signed" value="1" <?= (int) $d['signed'] ? 'checked' : '' ?>> Show "+" on positive values</label>

    <div class="form-actions">
        <a class="btn btn-secondary" href="<?= View::e($base) ?>data/">Cancel</a>
        <button class="btn btn-primary">Save and update pages</button>
    </div>
</form>

<div class="card">
    <h2>Used on</h2>
    <?php if (!$usage): ?><p class="muted">No page shows this data.</p><?php else: ?>
    <ul><?php foreach ($usage as $p): ?><li><a href="<?= View::e($p['path']) ?>" target="_blank" rel="noopener"><?= View::e($p['title']) ?></a> <span class="muted small mono"><?= View::e($p['path']) ?></span></li><?php endforeach; ?></ul>
    <?php endif; ?>
</div>

<?php if ($points): ?>
<details class="card">
    <summary><strong>History</strong> <span class="muted small">(<?= count($points) ?> values<?= $temp ? ', the chart on the page' : '' ?>)</span></summary>
    <table class="table">
        <thead><tr><th>Date</th><th>Value</th></tr></thead>
        <tbody><?php foreach ($points as $p): ?><tr><td class="small"><?= View::e(Format::date($p['date'])) ?></td><td><?= Datasets::number($p['value'], $d) ?></td></tr><?php endforeach; ?></tbody>
    </table>
</details>
<?php endif; ?>
