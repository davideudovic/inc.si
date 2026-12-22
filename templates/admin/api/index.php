<?php use App\Core\{View, Csrf, Format};
use App\Cms\ApiKeys;
$left = function (?string $exp): string {
    if (!$exp) return '';
    $s = strtotime($exp . ' UTC') - time();
    return $s <= 0 ? 'ended ' . Format::date($exp, true) : 'ends in ' . ($s >= 3600 ? floor($s / 3600) . ' h ' : '') . ceil(($s % 3600) / 60) . ' min';
};
?>
<div class="page-head">
    <h1>AI assistants</h1>
    <div class="actions"><a class="btn btn-secondary" href="<?= View::e($base) ?>api/instructions/">Edit instructions for AI</a></div>
</div>
<p class="muted">Claude and other assistants can write articles and pages and upload media through the inc.si API. Each assistant gets its own <strong>access key</strong> with its own permissions. Assistants can never delete anything, every request is logged, and edits can be undone in the <a href="<?= View::e($base) ?>api/log/">log</a>.</p>

<?php if ($new): ?>
<div class="card api-secret" id="new-key" role="status">
    <h2>Copy the message for the assistant</h2>
    <p>The message contains the key for <strong><?= View::e($new['name']) ?></strong> and everything the assistant needs. It is shown <strong>only this once</strong><?= !empty($new['permanent']) ? ', so keep it somewhere safe (a password manager or the instructions of a Claude project)' : '' ?>. If you lose it, revoke the key and create a new one.</p>
    <textarea id="api-prompt" rows="8" readonly class="mono" data-select-on-click><?= View::e($prompt) ?></textarea>
    <div class="form-actions"><button type="button" class="btn btn-primary" data-copy="#api-prompt">Copy message</button></div>
    <ul class="help">
        <li><strong>Claude</strong> (claude.ai or the desktop app): paste it as the first message of a new chat<?= !empty($new['permanent']) ? ', or into the instructions of a Claude project so every chat in it can use inc.si' : '' ?>.
            Once per account: Settings → Capabilities → turn on code execution and add <code>inc.si</code> to the allowed domains.
            Every author does this in their own account; in a Claude Team or Enterprise organization an owner must first allow it for the organization.</li>
        <li><strong>Claude Code, Codex and other coding assistants</strong>: paste it as the first message.</li>
        <li><strong>ChatGPT</strong>: a normal chat can't send requests to inc.si. Use your own GPT (<a href="#gpt">steps</a>) with this key<?= empty($new['permanent']) ? ' (a 1-hour key stops working in the GPT after an hour: for a GPT create a permanent key)' : '' ?>:
            <span class="api-copy"><input id="api-key" class="mono" type="text" readonly value="<?= View::e($new['public'] . '.' . $new['secret']) ?>" data-select-on-click><button type="button" class="btn btn-sm btn-secondary" data-copy="#api-key">Copy key</button></span></li>
    </ul>
    <p class="help">Paste it only into your own, private conversation: anyone who has the message can use the key<?= !empty($new['permanent']) ? ' until you revoke it' : ' for 1 hour' ?>.</p>
</div>
<?php endif; ?>

<div class="card" id="how">
    <h2>Connect an assistant</h2>
    <ol class="steps-list">
        <li><strong>Create a key</strong> (<a href="#create">form below</a>): name it after the assistant and person, e.g. <code>Claude - David</code>, choose its permissions and how long it works.</li>
        <li><strong>Copy the message</strong> that appears after you create it (one button).</li>
        <li><strong>Paste it</strong> into a new chat with the assistant. It reads the site's instructions and waits for your task.</li>
    </ol>
    <p class="help">Works with assistants that can send web requests themselves: Claude (with <code>inc.si</code> allowed in Settings → Capabilities), Claude Code, Codex and scripts. ChatGPT: <a href="#gpt">own GPT</a> with a permanent key.
        In Claude every author allows <code>inc.si</code> once in their own account (in a Team or Enterprise organization an owner allows it first).</p>
</div>

<?php $keyTable = function (array $rows) use ($base, $left) { ob_start(); ?>
<table class="table">
    <thead><tr><th>Assistant</th><th>Access</th><th>Permissions</th><th>Last used</th><th>Requests</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $k): $st = ApiKeys::state($k); $act = $base . 'api/keys/' . (int) $k['id'] . '/'; ?>
        <tr>
            <td><strong><?= View::e($k['name']) ?></strong><br><span class="mono small muted"><?= View::e($k['public_id']) ?> · …<?= View::e($k['secret_hint']) ?></span>
                <?= !$k['instructions_read_at'] && $st !== 'revoked' ? '<br><span class="small muted">Has not read the instructions yet</span>' : '' ?></td>
            <td class="small"><?= match ($st) {
                'active' => '<span class="badge badge-success">1 hour</span><br>' . View::e($left($k['expires_at'])),
                'permanent' => '<span class="badge badge-warn">Permanent</span>',
                'expired' => '<span class="badge badge-muted">Expired</span><br>' . View::e($left($k['expires_at'])),
                default => '<span class="badge badge-danger">Revoked</span><br>' . View::e(Format::date($k['revoked_at'], true)),
            } ?></td>
            <td class="small"><ul class="api-perm-list"><?php foreach (ApiKeys::describe($k) as $line): ?><li><?= View::e($line) ?></li><?php endforeach; ?></ul></td>
            <td class="small"><?= $k['last_used_at'] ? View::e(Format::date($k['last_used_at'], true)) . '<br><span class="muted mono">' . View::e((string) $k['last_ip']) . '</span>' : '<span class="muted">Never</span>' ?></td>
            <td><a href="<?= View::e($base) ?>api/log/?key=<?= (int) $k['id'] ?>"><?= Format::number((int) $k['requests']) ?></a></td>
            <td class="actions"><div class="api-actions">
            <?php if ($st !== 'revoked'): ?>
                <a class="btn btn-sm btn-secondary" href="<?= View::e($act) ?>permissions/">Edit permissions</a>
                <?php if ($st === 'permanent'): ?>
                    <form method="post" action="<?= View::e($act) ?>limit" data-confirm="Limit &quot;<?= View::e($k['name']) ?>&quot; to 1 hour? It can't be made permanent again; for permanent access you would create a new key."><?= Csrf::field() ?><button class="btn btn-sm btn-secondary">Limit to 1 hour</button></form>
                <?php else: ?>
                    <form method="post" action="<?= View::e($act) ?>extend"><?= Csrf::field() ?><button class="btn btn-sm btn-secondary">Extend by 1 hour</button></form>
                <?php endif; ?>
                <form method="post" action="<?= View::e($act) ?>revoke" data-confirm="Revoke &quot;<?= View::e($k['name']) ?>&quot;? The assistant can no longer connect. This can't be undone; you can create a new key."><?= Csrf::field() ?><button class="btn btn-sm btn-danger">Revoke key</button></form>
            <?php endif; ?>
            </div></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php return ob_get_clean(); };
$current = array_values(array_filter($keys, fn($k) => in_array(ApiKeys::state($k), ['active', 'permanent'], true)));
$previous = array_values(array_filter($keys, fn($k) => !in_array(ApiKeys::state($k), ['active', 'permanent'], true)));
?>
<h2>Active keys</h2>
<?php if (!$current): ?>
    <div class="empty">No active keys. Create one below.</div>
<?php else: ?>
    <?= $keyTable($current) ?>
<?php endif; ?>

<div class="grid-main api-create" id="create">
    <div class="col-main">
        <form class="card" method="post" action="<?= View::e($base) ?>api/keys/create">
            <?= Csrf::field() ?>
            <h2>Create a key</h2>
            <label class="field"><span>Name</span><input type="text" name="name" maxlength="120" required placeholder="Claude - David"><p class="help">Which assistant and who uses it. Shown in the log.</p></label>
            <fieldset class="api-perms">
                <legend>How long it works</legend>
                <label class="check"><input type="radio" name="access" value="hour" checked data-api-access> <strong>1 hour</strong>: for one task. You can extend it by an hour at a time.</label>
                <label class="check"><input type="radio" name="access" value="permanent" data-api-access> <strong>Permanent</strong>: works until you revoke it. For an assistant you use regularly.</label>
                <label class="check" data-api-understand hidden><input type="checkbox" name="understand" value="1"> I understand that anyone with the message can use this key until I revoke it.</label>
                <p class="help">Choose now: a key can't be made permanent later, because the message you copy tells the assistant how long its key works.</p>
            </fieldset>
            <?php $p = []; include __DIR__ . '/_perms.php'; ?>
            <p class="help">The defaults suit an outside author: own drafts only, at most 5 new items per 24 hours, changes to live content reviewed, no access to the list of forms. Change them any time with "Edit permissions".</p>
            <div class="form-actions"><button class="btn btn-primary">Create key</button></div>
        </form>
    </div>
    <div class="col-side">
        <div class="card small">
            <h2>Next</h2>
            <p>After you create the key, the page shows <strong>one message</strong> with the key and the instructions. Copy it and paste it into a new chat with the assistant.</p>
            <p class="muted">The message is shown only once. Permissions can be changed later; the duration can't be extended to permanent.</p>
            <p class="muted">For a ChatGPT GPT choose a permanent key: the GPT keeps the key, so a 1-hour key stops working there.</p>
        </div>
    </div>
</div>

<h2>Previous keys</h2>
<p class="muted">Expired and revoked keys. An expired key can be extended again; a revoked key can't.</p>
<?php if (!$previous): ?>
    <div class="empty">No previous keys.</div>
<?php else: ?>
    <?= $keyTable($previous) ?>
<?php endif; ?>

<div class="card" id="gpt">
    <h2>ChatGPT: own GPT with Actions</h2>
    <p>ChatGPT can reach inc.si only through a GPT you create yourself. Needs a paid plan; done once per person, with a <strong>permanent key</strong> (a 1-hour key stops working in the GPT after an hour).</p>
    <ol class="steps-list">
        <li>Open <a href="https://chatgpt.com/gpts/editor" target="_blank" rel="noopener">chatgpt.com/gpts/editor</a> and switch to <strong>Configure</strong>. Name e.g. <code>inc.si urednik</code>.</li>
        <li><strong>Instructions</strong>: paste the text below (it has no key in it).</li>
        <li>At the bottom, <strong>Create new action</strong>. Under <strong>Authentication</strong> choose <strong>API Key</strong>, auth type <strong>Bearer</strong>, and paste the permanent key (button "Copy key" after you create it, without the word Bearer).</li>
        <li><strong>Schema</strong> → <strong>Import from URL</strong>: <code><?= View::e($openapiUrl) ?></code></li>
        <li><strong>Create</strong> (top right) and share with <strong>Only me</strong>. The GPT carries the key, so never share its link.</li>
    </ol>
    <label class="field"><span>Instructions for the GPT</span>
        <textarea id="gpt-instructions" rows="5" readonly><?= View::e($gptInstructions) ?></textarea></label>
    <div class="form-actions"><button type="button" class="btn btn-secondary" data-copy="#gpt-instructions">Copy instructions</button></div>
    <p class="help">ChatGPT renames its menus often; if a label is different, look for the GPT editor's Actions section.</p>
</div>
