<?php use App\Core\View;
use App\Cms\{ApiKeys, ApiGuide};
/** Permission fields of an API key (create form and Permissions page). Expects $p (permission values), $authors, $categories. */
$p = ApiKeys::cleanPerms($p ?? []);
$sel = ApiKeys::categories($p);
?>
<fieldset class="api-perms">
    <legend>Author</legend>
    <label class="field"><span>Author of everything this key writes</span>
        <select name="author_id" data-api-author>
            <option value="">The assistant chooses the author for each publication</option>
            <?php foreach ($authors as $a): ?>
                <option value="<?= (int) $a['id'] ?>" <?= (int) $p['author_id'] === (int) $a['id'] ? 'selected' : '' ?>><?= View::e($a['name'] ?: $a['email']) ?></option>
            <?php endforeach; ?>
        </select>
        <p class="help">For an outside author choose them here: the key can then only publish under their name.</p></label>
</fieldset>

<fieldset class="api-perms">
    <legend>Content</legend>
    <label class="check"><input type="checkbox" name="can_create" value="1" <?= $p['can_create'] ? 'checked' : '' ?>> May create new content</label>
    <label class="field"><span>New items per 24 hours</span>
        <input type="number" name="daily_limit" min="1" max="1000" value="<?= View::e((string) ($p['daily_limit'] ?? '')) ?>" placeholder="No limit">
        <p class="help">Protects against mistakes or a runaway script. Empty = no limit.</p></label>
    <div class="field"><span>May edit existing content</span>
        <?php foreach (ApiKeys::EDIT_SCOPES as $v => $label): ?>
            <label class="check"><input type="radio" name="edit_scope" value="<?= $v ?>" <?= $p['edit_scope'] === $v ? 'checked' : '' ?> <?= $v === 'author' ? 'data-needs-author' : '' ?>> <?= View::e($label) ?></label>
        <?php endforeach; ?>
        <p class="help">"Only content of the fixed author" needs an author chosen above. Published content of others stays readable to every key.</p></div>
    <div class="field"><span>Sections</span>
        <?php foreach ($categories as $c): ?>
            <label class="check"><input type="checkbox" name="categories[]" value="<?= View::e($c['slug']) ?>" <?= in_array($c['slug'], $sel, true) ? 'checked' : '' ?>> <?= View::e($c['name']) ?></label>
        <?php endforeach; ?>
        <p class="help">The key sees, creates and edits content only in these sections. Templates (header, footer, menu) are never available through the API. In Testing every key publishes at once, because those pages open only with the testing password (Settings &gt; General).</p></div>
</fieldset>

<fieldset class="api-perms">
    <legend>Publishing and review</legend>
    <label class="check"><input type="checkbox" name="can_publish" value="1" <?= $p['can_publish'] ? 'checked' : '' ?>> May publish (without it: drafts only, a person publishes)</label>
    <label class="check"><input type="checkbox" name="review_live" value="1" <?= $p['review_live'] ? 'checked' : '' ?>> Changes to published content wait for an administrator's approval</label>
    <label class="check"><input type="checkbox" name="notify_admins" value="1" <?= $p['notify_admins'] ? 'checked' : '' ?>> E-mail administrators on every new item and change</label>
    <p class="help">URL (slug, parent page, section): any key may change it on drafts. On published content only a key that may publish, and the site adds a 301 redirect from the old URL automatically. Page JavaScript from any key waits for an administrator, except in Testing, where the person's yes in the chat is enough. Canonical URL and robots can never be set through the API.</p>
</fieldset>

<fieldset class="api-perms">
    <legend>Forms</legend>
    <label class="check"><input type="checkbox" name="can_automations" value="1" <?= $p['can_automations'] ? 'checked' : '' ?>> May list the forms (form keys for pages)</label>
    <p class="help">Read-only. E-mails after forms are run by the central lead system.</p>
</fieldset>
