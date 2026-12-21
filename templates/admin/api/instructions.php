<?php use App\Core\{View, Csrf}; ?>
<div class="page-head">
    <h1>Instructions for AI</h1>
    <a class="btn btn-link" href="<?= View::e($base) ?>api/">← Assistants &amp; keys</a>
</div>
<p class="muted">An assistant reads these instructions before it can do anything else (<code>GET /api/v1/instructions</code>). They consist of the key's access, the workflow, <strong>your site rules</strong> (below) and the design rules, components and graphic identity, which come straight from the <a href="<?= View::e($base) ?>design/">design system</a>, so they always match it.</p>
<form class="card" method="post" action="<?= View::e($base) ?>api/instructions/save">
    <?= Csrf::field() ?>
    <label class="field"><span>Site rules for AI assistants</span>
        <textarea name="api_rules" rows="14" class="mono"><?= View::e($rules) ?></textarea>
        <p class="help">One rule per line, in English or Slovenian. <?= $custom ? 'You changed the default rules.' : 'These are the default rules.' ?></p></label>
    <div class="form-actions">
        <?php if ($custom): ?><button class="btn btn-secondary" name="reset" value="1" data-confirm-click="Replace your rules with the default rules?">Reset to default rules</button><?php endif; ?>
        <button class="btn btn-primary">Save site rules</button>
    </div>
</form>
<div class="card">
    <h2>What an assistant receives</h2>
    <p class="help">Preview for a 1-hour key without publish permission.</p>
    <pre class="api-preview"><?= View::e($preview) ?></pre>
</div>
