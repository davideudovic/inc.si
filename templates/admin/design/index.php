<?php use App\Core\{View, Format, Icons}; ?>
<div class="page-head">
    <h1>Design</h1>
    <div style="display:flex;gap:8px">
        <a class="btn btn-secondary" href="<?= View::e($base) ?>design/system.html" target="_blank" rel="noopener">Open full page<?= Icons::svg('external-link', 16) ?></a>
        <a class="btn btn-primary" href="<?= View::e($base) ?>design/download"><?= Icons::svg('download', 16) ?>Download HTML</a>
    </div>
</div>
<p class="muted">
    The design system for inc.si: brand (logo, colours from the CGP), typography, spacing and every content element you can use, each with a live preview and copyable HTML.
    <strong>For AI assistants</strong> (Claude, ChatGPT…), use <em>Download HTML</em> and attach the file, or point Claude Code to <code>design/design-system.html</code> in the project.
    The download is one self-contained file; previews use the same stylesheet as the live site.
    <span class="small">Last updated <?= View::e(Format::date(gmdate('Y-m-d H:i:s', $updated), true)) ?>.</span>
</p>
<iframe src="<?= View::e($base) ?>design/system.html" title="Incrementum Design System" class="design-frame"></iframe>
