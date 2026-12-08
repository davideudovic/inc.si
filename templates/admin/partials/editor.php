<?php
/**
 * Code editor (CodeMirror 6) with tabs. Expects:
 *   $editorName  - form field for the HTML (e.g. "body"), $editorValue - its value
 * Optional:
 *   $editorCss   - string = show a CSS tab (field "css"); null = no tab
 *   $editorJs    - string = show a JS tab (field "js");  null = no tab
 *   $editorJsReadonly - true = JS is shown but can't be changed (non-admins)
 *   $editorPreview    - URL to POST the form to for a preview (button "Preview"); null = no preview
 */
use App\Core\{View, Icons};
$editorCss ??= null; $editorJs ??= null; $editorJsReadonly ??= false; $editorPreview ??= null;
$tabs = ['html' => ['HTML', $editorName, $editorValue]];
if ($editorCss !== null) $tabs['css'] = ['CSS', 'css', $editorCss];
if ($editorJs !== null) $tabs['js'] = ['JS', 'js', $editorJs];
$uid = 'ed-' . bin2hex(random_bytes(3));
?>
<script src="/assets/vendor/codemirror/codemirror.js?v=6.0.2" defer></script>
<div class="code-editor" data-code-editor id="<?= $uid ?>">
    <div class="code-toolbar">
        <div class="code-tabs" role="tablist" aria-label="Code">
            <?php $first = true; foreach ($tabs as $k => [$label, $field, $value]): ?>
                <button type="button" role="tab" id="<?= $uid ?>-tab-<?= $k ?>" aria-controls="<?= $uid ?>-panel-<?= $k ?>"
                        aria-selected="<?= $first ? 'true' : 'false' ?>" data-tab="<?= $k ?>"><?= $label ?><span class="code-dot" data-dot hidden title="Contains code"></span></button>
            <?php $first = false; endforeach; ?>
        </div>
        <div class="code-actions">
            <button type="button" class="btn btn-sm btn-secondary" data-insert-media data-only="html"><?= Icons::svg('photo', 16) ?>Insert image</button>
            <a class="btn btn-sm btn-secondary" href="<?= View::e($base) ?>media/icons/" target="_blank" rel="noopener" data-only="html"><?= Icons::svg('icons', 16) ?>Icons<?= Icons::svg('external-link', 16) ?></a>
            <?php if ($editorPreview): ?>
                <button type="submit" class="btn btn-sm btn-secondary" formaction="<?= View::e($editorPreview) ?>" formtarget="<?= $uid ?>-frame" formnovalidate data-preview><?= Icons::svg('eye', 16) ?>Preview</button>
            <?php endif; ?>
        </div>
    </div>
    <?php $first = true; foreach ($tabs as $k => [$label, $field, $value]): ?>
        <div class="code-panel" role="tabpanel" id="<?= $uid ?>-panel-<?= $k ?>" aria-labelledby="<?= $uid ?>-tab-<?= $k ?>" data-panel="<?= $k ?>" <?= $first ? '' : 'hidden' ?>>
            <?php if ($k === 'css'): ?>
                <p class="code-note">Applies to this page only: selectors are scoped automatically (<code>h2 { … }</code> styles only this page's H2). Prefer the design-system classes; repeat-use styles belong in <code>site.css</code>.</p>
            <?php elseif ($k === 'js'): ?>
                <p class="code-note"><?= $editorJsReadonly ? '<strong>Read only:</strong> only administrators can change page JavaScript.' : 'Runs on this page for every visitor, after the page has loaded. No trackers or external scripts here: they must go through the cookie consent.' ?></p>
            <?php endif; ?>
            <textarea name="<?= View::e($field) ?>" data-lang="<?= $k ?>" spellcheck="false" class="code-source"
                <?= $k === 'js' && $editorJsReadonly ? 'readonly data-readonly' : '' ?>><?= View::e($value) ?></textarea>
        </div>
    <?php $first = false; endforeach; ?>
    <?php if ($editorPreview): ?>
        <dialog class="code-preview" data-preview-dialog aria-label="Preview">
            <div class="code-preview-bar">
                <strong>Preview <small class="muted">(not saved)</small></strong>
                <div class="seg" role="group" aria-label="Preview width">
                    <button type="button" data-width="100%" aria-pressed="true">Desktop</button>
                    <button type="button" data-width="390px" aria-pressed="false">Phone</button>
                </div>
                <button type="button" class="btn btn-sm btn-secondary" data-preview-close>Close preview</button>
            </div>
            <div class="code-preview-stage">
                <iframe name="<?= $uid ?>-frame" title="Page preview" sandbox="allow-scripts allow-forms allow-popups"></iframe>
            </div>
        </dialog>
    <?php endif; ?>
</div>
