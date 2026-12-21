<?php use App\Core\{View, Csrf, Format};
use App\Cms\{ApiKeys, OAuth};
$left = function (?string $exp): string {
    if (!$exp) return '';
    $s = strtotime($exp . ' UTC') - time();
    return $s <= 0 ? 'ended ' . Format::date($exp, true) : 'ends in ' . ($s >= 3600 ? floor($s / 3600) . ' h ' : '') . ceil(($s % 3600) / 60) . ' min';
};
$apiBase = ($baseUrl ?: 'https://inc.si') . '/api/v1';
?>
<div class="page-head">
    <h1>AI assistants</h1>
    <div class="actions"><a class="btn btn-secondary" href="<?= View::e($base) ?>api/instructions/">Edit instructions for AI</a></div>
</div>
<p class="muted">Claude, ChatGPT or Grok can write articles and pages, upload media and edit the automatic e-mails after forms. Each assistant gets its own <strong>access key</strong> (who it is and what it may do) and connects through the <strong>inc.si connector</strong> (how it reaches the site). Assistants can never delete anything, every request is logged, and edits can be undone in the <a href="<?= View::e($base) ?>api/log/">log</a>.</p>

<div class="card" id="connect">
    <h2>Connect an assistant in 3 steps</h2>
    <ol class="steps-list">
        <li><strong>Create a key</strong> (<a href="#create">form below</a>): name it after the assistant and person, e.g. <code>Claude - David</code>, and choose its permissions.</li>
        <li><strong>Make it permanent</strong> (button "Make permanent" after you create it): a connector stops working when its key expires after 1 hour.</li>
        <li><strong>Add the connector</strong> in the assistant with the address below. When an inc.si page opens, paste the key and click <strong>Poveži</strong>. The key is typed only there, never into the chat.</li>
    </ol>
    <?php $assistantsId = 'api'; include __DIR__ . '/_assistants.php'; ?>
    <details>
        <summary>Message for another person (copy and send with their key)</summary>
        <textarea id="mcp-msg" rows="13" readonly><?= View::e($message) ?></textarea>
        <div class="form-actions"><button type="button" class="btn btn-secondary" data-copy="#mcp-msg">Copy message</button></div>
    </details>
</div>

<?php if ($new): ?>
<div class="card api-secret" role="status">
    <h2>Copy the key now</h2>
    <p>The key is shown <strong>only this once</strong>. If you lose it, revoke it and create a new one.</p>
    <ol class="steps-list">
        <li>Copy the access token below and keep it until step 3.</li>
        <li><a class="btn btn-sm btn-secondary" href="<?= View::e($base) ?>api/keys/<?= (int) $new['id'] ?>/permanent/">Make permanent</a> so the connector keeps working after 1 hour.</li>
        <li>Add the connector <code class="mono"><?= View::e($mcpUrl) ?></code> in Claude, ChatGPT or Grok (<a href="#connect">steps above</a>) and paste the token on the inc.si page that opens.</li>
    </ol>
    <label class="field"><span>Access token (for "Authorization: Bearer …")</span><input type="text" readonly class="mono" value="<?= View::e($new['public'] . '.' . $new['secret']) ?>" data-select-on-click></label>
    <div class="grid-2">
        <label class="field"><span>Public ID</span><input type="text" readonly class="mono" value="<?= View::e($new['public']) ?>" data-select-on-click></label>
        <label class="field"><span>Secret</span><input type="text" readonly class="mono" value="<?= View::e($new['secret']) ?>" data-select-on-click></label>
    </div>
    <?php
    $token = $new['public'] . '.' . $new['secret'];
    $prompt = "Povezal te bom s CMS-jem spletne strani inc.si (Incrementum d.o.o.) prek REST API-ja.\n\n"
        . "Osnovni URL: {$apiBase}\n"
        . "Avtorizacija: vsaki zahtevi dodaj glavo\nAuthorization: Bearer {$token}\n"
        . "Opis API-ja (OpenAPI): {$apiBase}/openapi.json\n\n"
        . "Postopek:\n"
        . "1. Najprej pokliči GET {$apiBase}/instructions in navodila v celoti preberi. Dokler jih ne prebereš, API zavrne vse ostale zahteve. Vsebujejo potek objave, pravila strani in grafično podobo (design system).\n"
        . "2. Nato pokliči GET {$apiBase}/elements in uporabljaj samo komponente od tam.\n"
        . "3. Pri vsakem odgovoru preveri polje \"warnings\" in popravi, kar je navedeno.\n"
        . "Zahteve pošiljaj neposredno iz svojega okolja (orodje za kodo ali spletne zahteve), ne prek brskalnika. Če domena inc.si v tvojem okolju ni dosegljiva, mi to povej, namesto da iščeš drugo pot.\n"
        . "Grafov ne nalagaj kot sliko: zapiši jih kot figure.chart s tabelo podatkov (razdelek Charts v navodilih). Slike nalagaj z javne povezave (url) ali kot multipart datoteko; base64 samo za majhne datoteke.\n"
        . "4. Ko končaš, mi sporoči naslov, status in povezavo edit_url za pregled v adminu.\n"
        . "Tvoje pravice so v navodilih in v GET {$apiBase} (polje key.permissions). Zahteve izven njih API zavrne (403); v tem primeru mi to sporoči.\n"
        . "Nove vsebine shrani kot osnutek (draft), razen če te izrecno prosim za objavo in ti ključ to dovoli.\n"
        . "Dostop velja 1 uro, nato ga lahko podaljšam. Ničesar ne moreš izbrisati.\n"
        . "Žetona ne zapisuj v vsebino, datoteke ali kodo in ga ne deli naprej.\n\n"
        . "Ko si pripravljen, potrdi, da si prebral navodila, in počakaj na mojo nalogo.";
    ?>
    <details>
    <summary>Without the connector: prompt for Claude Code or a script (REST API)</summary>
    <label class="field"><span>Prompt for the assistant (contains the token)</span>
        <textarea id="api-prompt" rows="20" readonly class="mono" data-select-on-click><?= View::e($prompt) ?></textarea>
        <p class="help">Only for tools that send HTTP requests themselves (Claude Code, scripts). In claude.ai use the connector instead. Paste it as the first message. It contains the access token, so paste it only into a private conversation with the assistant.</p></label>
    <div class="form-actions"><button type="button" class="btn btn-secondary" data-copy="#api-prompt">Copy prompt</button></div>
    </details>
</div>
<?php endif; ?>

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
                    <form method="post" action="<?= View::e($act) ?>limit"><?= Csrf::field() ?><button class="btn btn-sm btn-secondary">Limit to 1 hour</button></form>
                <?php else: ?>
                    <a class="btn btn-sm btn-secondary" href="<?= View::e($act) ?>permanent/">Make permanent</a>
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
            <?php $p = []; include __DIR__ . '/_perms.php'; ?>
            <p class="help">The defaults suit an outside author: own drafts only, changes to live content reviewed, no access to the list of forms. Change them any time with "Edit permissions".</p>
            <div class="form-actions"><button class="btn btn-primary">Create key for 1 hour</button></div>
        </form>
    </div>
    <div class="col-side">
        <div class="card small">
            <h2>Next</h2>
            <p>After you create the key, make it <strong>permanent</strong> and add the connector (<a href="#connect">3 steps</a>). New keys work for 1 hour so a key you forget about can't be used later.</p>
            <p class="muted">For a one-off task with Claude Code or a script, a 1-hour key and the REST prompt are enough.</p>
        </div>
    </div>
</div>

<div class="card" id="connections">
    <h2>Connected assistants</h2>
    <?php if (!$connections): ?><p class="muted">No assistant is connected through the connector.</p><?php else: ?>
    <table class="table">
        <thead><tr><th>Assistant</th><th>Access key</th><th>Connected</th><th>Last used</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($connections as $c): ?>
            <tr>
                <td><?= View::e(OAuth::clientLabel(['name' => $c['client_name'], 'redirect_uris' => json_decode((string) $c['redirect_uris'], true) ?: []])) ?></td>
                <td><?= View::e($c['key_name']) ?></td>
                <td class="small"><?= View::e(Format::date($c['connected_at'], true)) ?></td>
                <td class="small"><?= $c['last_used_at'] ? View::e(Format::date($c['last_used_at'], true)) : '<span class="muted">never</span>' ?></td>
                <td><form method="post" action="<?= View::e($base) ?>api/connect/disconnect"><?= Csrf::field() ?><input type="hidden" name="grant" value="<?= View::e($c['grant_id']) ?>">
                    <button class="btn btn-sm btn-danger" data-confirm-click="Disconnect this assistant? It has to connect again with a key.">Disconnect</button></form></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
    <p class="help">Revoking a key also disconnects every assistant that uses it.</p>
</div>

<h2>Previous keys</h2>
<p class="muted">Expired and revoked keys. An expired key can be extended again; a revoked key can't.</p>
<?php if (!$previous): ?>
    <div class="empty">No previous keys.</div>
<?php else: ?>
    <?= $keyTable($previous) ?>
<?php endif; ?>

<details class="card" id="other">
    <summary>Other ways to connect: ChatGPT GPT with Actions, REST API</summary>
    <h3 id="gpt">ChatGPT: own GPT with Actions</h3>
    <p>For ChatGPT accounts where Developer mode is not available. Needs a paid plan to create the GPT.</p>
    <ol class="steps-list">
        <li>ChatGPT → <strong>GPTs</strong> → <strong>Create</strong> → <strong>Configure</strong>. Name e.g. <code>inc.si urednik</code>.</li>
        <li><strong>Instructions</strong>: paste the text below.</li>
        <li><strong>Actions</strong> → Create new action → <strong>Import from URL</strong>: <code><?= View::e($openapiUrl) ?></code></li>
        <li><strong>Authentication</strong> → API Key, Auth type <strong>Bearer</strong>, paste the access key.</li>
        <li>Save as <strong>Only me</strong>. The GPT carries the key, so never share its link; each person makes their own GPT with their own key.</li>
    </ol>
    <label class="field"><span>Instructions for the GPT</span>
        <textarea id="gpt-instructions" rows="7" readonly><?= View::e($gptInstructions) ?></textarea></label>
    <div class="form-actions"><button type="button" class="btn btn-secondary" data-copy="#gpt-instructions">Copy instructions</button></div>
    <p class="help">Images: the GPT can upload a picture the person adds to the chat, or import one from a public link.</p>
    <h3 id="rest">Any other tool (REST API)</h3>
    <p>Programs and assistants that send HTTP requests themselves (Claude Code, scripts) use the API directly: <code><?= View::e($apiUrl) ?></code>, description <code><?= View::e($openapiUrl) ?></code>,
        header <code>Authorization: Bearer &lt;key&gt;</code>. The prompt shown after you create a key contains all of this.</p>
    <p class="help">Claude in claude.ai: use the connector. Without it, Claude can only reach inc.si from its code environment if inc.si is on the allowed domains (Settings → Capabilities).</p>
</details>
