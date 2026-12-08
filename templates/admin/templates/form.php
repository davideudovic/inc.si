<?php use App\Core\{View, Csrf};
$key = $item['tkey'];
$d = fn(string $k, string $def = '') => View::e($tdata[$k] ?? $def);
?>
<div class="page-head">
    <h1><?= $item['id'] ? View::e($item['name']) : 'New template' ?></h1>
    <a class="btn btn-link" href="<?= View::e($base) ?>templates/">← All templates</a>
</div>

<form method="post" action="<?= View::e($base) ?>templates/save">
    <?= Csrf::field() ?>
    <input type="hidden" name="id" value="<?= View::e($item['id'] ?? '') ?>">
    <div class="grid-main">
        <div class="col-main">
            <div class="card">
                <?php if ($key === 'header'): ?>
                    <h2>Header</h2>
                    <div class="field">
                        <span class="label">Logo</span>
                        <?php $fieldName = 'logo_media_id'; $media = $logo; $fieldHelp = 'Empty = default Incrementum logo.';
                        include __DIR__ . '/../partials/media-field.php'; ?>
                    </div>
                    <input type="hidden" name="sticky" value="0">
                    <label class="check"><input type="checkbox" name="sticky" value="1" <?= ($tdata['sticky'] ?? '1') === '1' ? 'checked' : '' ?>>
                        Sticky header - stays at the top and shrinks when the page is scrolled</label>
                    <p class="help">The navigation links are edited in the <a href="<?= View::e($base) ?>templates/<?= (int) ($menuId ?? 0) ?>/edit/">Menu</a> template.</p>
                    <label class="field narrow" style="max-width:320px"><span>Phone (left of the logo)</span><input type="text" name="phone" value="<?= $d('phone') ?>" placeholder="041 344 973">
                        <p class="help">Shown as a tap-to-call link; hidden on mobile (it moves into the menu).</p></label>
                    <div class="grid-2">
                        <label class="field"><span>Button label</span><input type="text" name="cta_label" value="<?= $d('cta_label') ?>" placeholder="e.g. Kontakt"></label>
                        <label class="field"><span>Button URL</span><input type="text" name="cta_url" value="<?= $d('cta_url') ?>" placeholder="/kontakt"></label>
                    </div>
                    <div class="field">
                        <span class="label">Extra HTML <small class="muted">(optional, shown under the navigation bar)</small></span>
                        <?php $editorName = 'body'; $editorValue = $item['body'] ?? ''; include __DIR__ . '/../partials/editor.php'; ?>
                    </div>

                <?php elseif ($key === 'menu'): ?>
                    <h2>Menu</h2>
                    <p class="help">The site menu as an HTML list: one <code>&lt;li&gt;&lt;a href="…"&gt;Label&lt;/a&gt;&lt;/li&gt;</code> per item, at most 6–7 items.
                        A nested <code>&lt;ul&gt;</code> inside an item makes a dropdown (one level). Links to sections of the homepage (<code>/#kontakt</code>)
                        are highlighted while that section is on screen. Only labels, links and nesting are used: the site draws the menu itself
                        (desktop bar, mobile panel), so classes and styles here have no effect.</p>
                    <div class="field">
                        <span class="label">Menu items</span>
                        <?php $editorName = 'body'; $editorValue = $item['body'] ?? ''; include __DIR__ . '/../partials/editor.php'; ?>
                    </div>
                    <details class="help"><summary>Example with a dropdown</summary>
<pre class="mono small">&lt;ul&gt;
  &lt;li&gt;&lt;a href="/dovoljenja"&gt;Dovoljenja&lt;/a&gt;&lt;/li&gt;
  &lt;li&gt;Storitve
    &lt;ul&gt;
      &lt;li&gt;&lt;a href="/storitve/upravljanje"&gt;Upravljanje portfelja&lt;/a&gt;&lt;/li&gt;
      &lt;li&gt;&lt;a href="/storitve/hramba"&gt;Hramba&lt;/a&gt;&lt;/li&gt;
    &lt;/ul&gt;
  &lt;/li&gt;
  &lt;li&gt;&lt;a href="/novice"&gt;Novice&lt;/a&gt;&lt;/li&gt;
&lt;/ul&gt;</pre></details>

                <?php elseif ($key === 'cookie-notice'): ?>
                    <h2>Cookie notice</h2>
                    <div class="field">
                        <span class="label">Notice text</span>
                        <?php $editorName = 'body'; $editorValue = $item['body'] ?? ''; include __DIR__ . '/../partials/editor.php'; ?>
                    </div>
                    <div class="grid-3">
                        <label class="field"><span>Accept button</span><input type="text" name="accept_label" value="<?= $d('accept_label') ?>"></label>
                        <label class="field"><span>Reject button</span><input type="text" name="reject_label" value="<?= $d('reject_label') ?>"></label>
                        <label class="field"><span>Settings button</span><input type="text" name="settings_label" value="<?= $d('settings_label') ?>"></label>
                        <label class="field"><span>Save choice button</span><input type="text" name="save_label" value="<?= $d('save_label') ?>"></label>
                        <label class="field"><span>Policy link text</span><input type="text" name="policy_label" value="<?= $d('policy_label') ?>"></label>
                    </div>
                    <div class="grid-2">
                        <label class="field"><span>"Analitični" description</span><textarea name="analytics_text" rows="2"><?= $d('analytics_text') ?></textarea></label>
                        <label class="field"><span>"Oglaševalski" description</span><textarea name="marketing_text" rows="2"><?= $d('marketing_text') ?></textarea>
                            <p class="help">Name the ad platforms you use. A category only appears when it has a tracker in Settings → Integrations.</p></label>
                    </div>
                    <div class="grid-2">
                        <label class="field">
                            <span>Cookie policy page</span>
                            <select name="policy_content_id">
                                <option value="">- none -</option>
                                <?php foreach ($pages as $p): ?>
                                    <option value="<?= (int) $p['id'] ?>" <?= ($tdata['policy_content_id'] ?? '') == $p['id'] ? 'selected' : '' ?>><?= View::e($p['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span>Position</span>
                            <select name="position">
                                <?php foreach (['bottom' => 'Bottom bar', 'bottom-left' => 'Bottom-left box', 'center' => 'Centered dialog'] as $v => $l): ?>
                                    <option value="<?= $v ?>" <?= ($tdata['position'] ?? 'bottom') === $v ? 'selected' : '' ?>><?= $l ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <input type="hidden" name="blocks_analytics" value="0">
                    <label class="check"><input type="checkbox" name="blocks_analytics" value="1" <?= ($tdata['blocks_analytics'] ?? '1') === '1' ? 'checked' : '' ?>>
                        Load Google Analytics / Tag Manager only after the visitor accepts (GDPR). Advertising trackers always wait for consent.</label>

                <?php elseif ($key === 'newsletter'): ?>
                    <h2>Newsletter sign-up</h2>
                    <div class="field">
                        <span class="label">Block content</span>
                        <?php $editorName = 'body'; $editorValue = $item['body'] ?? ''; include __DIR__ . '/../partials/editor.php'; ?>
                        <p class="help">Keep the <code>&lt;form action="/obrazec" data-form="newsletter"&gt;</code> with an <code>email</code> field and the required <code>consent</code> checkbox. <code>data-success</code> is the thank-you text shown in place. Sign-ups are stored in Forms (form "newsletter") and e-mailed to Settings → Email recipients.</p>
                    </div>
                    <input type="hidden" name="show_footer" value="0">
                    <label class="check"><input type="checkbox" name="show_footer" value="1" <?= ($tdata['show_footer'] ?? '1') === '1' ? 'checked' : '' ?>>
                        Show in the footer on every page</label>
                    <label class="field"><span>Hide on</span><textarea name="hide_paths" rows="3" class="mono" placeholder="/posvet"><?= $d('hide_paths') ?></textarea>
                        <p class="help">One path per line; <code>/novice/*</code> hides it on a whole section. Insert it in a page's content too with <code>{{block:newsletter}}</code> (e.g. homepage Dogodki); the footer keeps its own copy.</p></label>

                <?php else: ?>
                    <label class="field"><span>Name</span><input type="text" name="name" value="<?= View::e($item['name']) ?>" required></label>
                    <?php if (!$item['id']): ?>
                        <label class="field"><span>Key</span><input type="text" name="tkey" class="mono" placeholder="auto from name"></label>
                    <?php endif; ?>
                    <div class="field">
                        <span class="label">Content</span>
                        <?php $editorName = 'body'; $editorValue = $item['body'] ?? ''; include __DIR__ . '/../partials/editor.php'; ?>
                    </div>
                <?php endif; ?>
                <?php if ($item['is_system']): ?><input type="hidden" name="name" value="<?= View::e($item['name']) ?>"><?php endif; ?>
                <p class="help">Placeholders: <code>{year}</code>, <code>{site_name}</code>.<?php if (!in_array($key, ['header', 'menu', 'footer', 'cookie-notice'], true) && $item['id']): ?> Insert this block in any page's content with <code>{{block:<?= View::e($key) ?>}}</code>.<?php endif; ?></p>
            </div>
        </div>
        <div class="col-side">
            <div class="card">
                <label class="check"><input type="checkbox" name="is_active" value="1" <?= $item['is_active'] ? 'checked' : '' ?>> Active</label>
                <?php if ($item['id']): ?><p class="muted small">Key: <code><?= View::e($key) ?></code></p><?php endif; ?>
                <div class="form-actions"><button class="btn btn-primary">Save template</button></div>
            </div>
        </div>
    </div>
</form>

<?php if ($item['id'] && !$item['is_system']): ?>
<form method="post" action="<?= View::e($base) ?>templates/<?= (int) $item['id'] ?>/delete" class="danger-zone" data-confirm="Delete this template?">
    <?= Csrf::field() ?><button class="btn btn-danger btn-sm">Delete template</button>
</form>
<?php endif; ?>
