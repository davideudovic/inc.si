<?php use App\Core\{View, Csrf, Format};
use App\Cms\ApiKeys;
$left = function (?string $exp): string {
    if (!$exp) return '';
    $s = strtotime($exp . ' UTC') - time();
    return $s <= 0 ? 'ended ' . Format::date($exp, true) : 'ends in ' . ($s >= 3600 ? floor($s / 3600) . ' h ' : '') . ceil(($s % 3600) / 60) . ' min';
};
$apiBase = ($baseUrl ?: 'https://inc.si') . '/api/v1';
?>
<div class="page-head">
    <h1>API access for AI assistants</h1>
    <div class="actions"><a class="btn btn-secondary" href="<?= View::e($base) ?>api/instructions/">Edit instructions for AI</a></div>
</div>
<p class="muted">Give Claude, ChatGPT or another assistant its own key to write articles and pages, upload media and edit the automatic e-mails after forms. New keys work for <strong>1 hour</strong>; extend them or make them permanent below. Assistants can never delete anything, every request is logged, and edits can be undone in the <a href="<?= View::e($base) ?>api/log/">log</a>.</p>

<?php if ($new): ?>
<div class="card api-secret" role="status">
    <h2>Copy the key now</h2>
    <p>The secret is shown <strong>only this once</strong>. Give the assistant the access token (or the public ID and secret separately). If you lose it, revoke the key and create a new one.</p>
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
        . "4. Ko končaš, mi sporoči naslov, status in povezavo edit_url za pregled v adminu.\n"
        . "Urejaš lahko tudi samodejna zaporedja e-poštnih sporočil po oddaji obrazcev (GET {$apiBase}/automations), npr. povezavo do e-knjige in nadaljevanja.\n\n"
        . (!empty($new['can_publish'])
            ? "Tvoj ključ sme objavljati, a nove vsebine shrani kot osnutek (draft), razen če te izrecno prosim za objavo.\n"
            : "Tvoj ključ sme ustvarjati in urejati samo osnutke (draft). Objavim jih jaz.\n")
        . "Dostop velja 1 uro, nato ga lahko podaljšam. Ničesar ne moreš izbrisati.\n"
        . "Žetona ne zapisuj v vsebino, datoteke ali kodo in ga ne deli naprej.\n\n"
        . "Ko si pripravljen, potrdi, da si prebral navodila, in počakaj na mojo nalogo.";
    ?>
    <label class="field"><span>Prompt for the assistant (contains the token)</span>
        <textarea id="api-prompt" rows="20" readonly class="mono" data-select-on-click><?= View::e($prompt) ?></textarea>
        <p class="help">Paste it into Claude, ChatGPT or another assistant as the first message. It contains the access token, so paste it only into a private conversation with the assistant.</p></label>
    <div class="form-actions"><button type="button" class="btn btn-primary" data-copy="#api-prompt">Copy prompt</button></div>
</div>
<?php endif; ?>

<?php $keyTable = function (array $rows) use ($base, $left) { ob_start(); ?>
<table class="table">
    <thead><tr><th>Assistant</th><th>Access</th><th>May publish</th><th>Last used</th><th>Requests</th><th></th></tr></thead>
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
            <td class="small"><?= $k['can_publish'] ? '<span class="badge badge-warn">Yes</span>' : 'Drafts only' ?></td>
            <td class="small"><?= $k['last_used_at'] ? View::e(Format::date($k['last_used_at'], true)) . '<br><span class="muted mono">' . View::e((string) $k['last_ip']) . '</span>' : '<span class="muted">Never</span>' ?></td>
            <td><a href="<?= View::e($base) ?>api/log/?key=<?= (int) $k['id'] ?>"><?= Format::number((int) $k['requests']) ?></a></td>
            <td class="actions"><div class="api-actions">
            <?php if ($st !== 'revoked'): ?>
                <?php if ($k['can_publish']): ?>
                    <form method="post" action="<?= View::e($act) ?>publish-off"><?= Csrf::field() ?><button class="btn btn-sm btn-secondary">Allow drafts only</button></form>
                <?php else: ?>
                    <form method="post" action="<?= View::e($act) ?>publish-on" data-confirm="Let &quot;<?= View::e($k['name']) ?>&quot; publish content and change published pages without review?"><?= Csrf::field() ?><button class="btn btn-sm btn-secondary">Allow publishing</button></form>
                <?php endif; ?>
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

<div class="grid-main api-create">
    <div class="col-main">
        <form class="card" method="post" action="<?= View::e($base) ?>api/keys/create">
            <?= Csrf::field() ?>
            <h2>Create a key</h2>
            <label class="field"><span>Name</span><input type="text" name="name" maxlength="120" required placeholder="Claude - David"><p class="help">Which assistant and who uses it. Shown in the log.</p></label>
            <label class="check"><input type="checkbox" name="can_publish" value="1"> May publish and change published content (without it: drafts only, a person publishes)</label>
            <p class="help">The assistant names the author for each publication itself. Page JavaScript from any key always waits for an administrator's approval; HTML and CSS are published directly by keys with this permission.</p>
            <div class="form-actions"><button class="btn btn-primary">Create key for 1 hour</button></div>
        </form>
    </div>
    <div class="col-side">
        <div class="card small">
            <h2>How to connect</h2>
            <p><strong>ChatGPT</strong> (Custom GPT): Configure → Actions → Create new action → Import from URL <code class="mono"><?= View::e($apiBase) ?>/openapi.json</code>. Authentication: API key, type Bearer, paste the access token.</p>
            <p><strong>Claude</strong> (Claude Code, Claude with tools, or any script): give it the base URL <code class="mono"><?= View::e($apiBase) ?></code> and the access token, and ask it to start with <code>GET /instructions</code>.</p>
            <p><strong>Others</strong>: any tool that can send HTTPS requests with the header <code>Authorization: Bearer &lt;token&gt;</code>.</p>
            <p class="muted">The first request must be <code>GET /instructions</code>: until then every other request is refused (428).</p>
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
