<?php use App\Core\{View, Format}; ?>
<div class="page-head"><h1>Icons</h1></div>
<p class="muted">Tabler Icons <?= View::e($version) ?> (outline, MIT): <?= Format::number($count) ?> icons, drawn with a 1.5px line in the text colour.
    Click an icon to copy its placeholder, then paste it into page content or a template, e.g. <code>&#123;icon:phone}</code> or with a size <code>&#123;icon:phone 20}</code> (16, 20, 24, 32, 40, 48).
    The colourful PNG icons are in the Library under the Ikone category.</p>

<div class="card" data-icon-browser data-src="<?= View::e($base) ?>media/icons.json?v=<?= View::e($version) ?>">
    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
        <label class="field" style="flex:1 1 260px;margin:0"><span>Search (English names and tags)</span>
            <input type="search" data-icon-q placeholder="e.g. phone, euro, chart, shield" autocomplete="off"></label>
        <label class="field" style="flex:0 1 220px;margin:0"><span>Category</span>
            <select data-icon-cat><option value="">All categories</option></select></label>
    </div>
    <p class="muted small" style="margin:12px 0 0" data-icon-status aria-live="polite">Loading icons…</p>
    <div class="icon-browser" data-icon-grid></div>
</div>
