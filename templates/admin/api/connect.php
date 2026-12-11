<?php use App\Core\{View, Csrf, Format}; use App\Cms\OAuth; ?>
<div class="page-head">
    <h1>Connect an AI assistant</h1>
    <a class="btn btn-link" href="<?= View::e($base) ?>api/">← Access keys</a>
</div>
<p class="muted">Three ways to let an assistant write on the site. All of them use an access key (Admin → API) and its permissions, and every request lands in the <a href="<?= View::e($base) ?>api/log/">log</a>.
    For a lasting connection give the person a <strong>permanent key</strong>: a connection stops working when its key expires or is revoked.</p>

<div class="card" id="mcp">
    <h2>1. Claude or ChatGPT connector (recommended)</h2>
    <p>The assistant connects with this address. No installation, and the key is typed once on an inc.si page, never into the chat.</p>
    <div class="api-copy"><input id="mcp-url" class="mono" type="text" readonly value="<?= View::e($mcpUrl) ?>"><button type="button" class="btn btn-secondary" data-copy="#mcp-url">Copy</button></div>
    <div class="grid-2 align-start">
        <div>
            <h3>Claude (claude.ai, desktop app)</h3>
            <ol class="steps-list">
                <li>Settings → <strong>Connectors</strong> → <strong>Add custom connector</strong>.</li>
                <li>Name <code>inc.si</code>, URL the address above → <strong>Add</strong>.</li>
                <li><strong>Connect</strong>: an inc.si page opens. Paste the access key → <strong>Poveži</strong>.</li>
                <li>In a chat, turn on <em>inc.si</em> in the tools menu and ask, e.g. "Napiši novico o …".</li>
            </ol>
            <p class="help">Team and Enterprise: an organisation owner adds the connector first (Organization settings → Connectors).</p>
        </div>
        <div>
            <h3>ChatGPT (paid plans)</h3>
            <ol class="steps-list">
                <li>Settings → <strong>Apps &amp; Connectors</strong> → Advanced settings → turn on <strong>Developer mode</strong>.</li>
                <li><strong>Create</strong> a connector: name <code>inc.si</code>, MCP server URL the address above, authentication <strong>OAuth</strong> → Create.</li>
                <li>An inc.si page opens. Paste the access key → <strong>Poveži</strong>.</li>
                <li>In a chat choose <em>Developer mode</em> → <em>inc.si</em> in the tools menu.</li>
            </ol>
            <p class="help">Business and Enterprise: an admin may have to allow custom connectors in the workspace settings.</p>
        </div>
    </div>
    <label class="field"><span>Message for the person (copy and send with their key)</span>
        <textarea id="mcp-msg" rows="9" readonly><?= View::e($message) ?></textarea></label>
    <div class="form-actions"><button type="button" class="btn btn-secondary" data-copy="#mcp-msg">Copy message</button></div>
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
    <p class="help">Revoking a key in Access keys also disconnects every assistant that uses it.</p>
</div>

<div class="card" id="gpt">
    <h2>2. ChatGPT: own GPT with Actions</h2>
    <p>For ChatGPT accounts where Developer mode is not available. Needs a paid plan to create the GPT.</p>
    <ol class="steps-list">
        <li>ChatGPT → <strong>GPTs</strong> → <strong>Create</strong> → <strong>Configure</strong>. Name e.g. <code>inc.si urednik</code>.</li>
        <li><strong>Instructions</strong>: paste the text below.</li>
        <li><strong>Actions</strong> → Create new action → <strong>Import from URL</strong>: <code><?= View::e($openapiUrl) ?></code></li>
        <li><strong>Authentication</strong> → API Key, Auth type <strong>Bearer</strong>, paste the access key.</li>
        <li>Save as <strong>Only me</strong>. The GPT carries the key, so never share its link; each person makes their own GPT with their own key.</li>
    </ol>
    <label class="field"><span>Instructions for the GPT</span>
        <textarea id="gpt-instructions" rows="6" readonly><?= View::e($gptInstructions) ?></textarea></label>
    <div class="form-actions"><button type="button" class="btn btn-secondary" data-copy="#gpt-instructions">Copy instructions</button></div>
    <p class="help">Images: the GPT can upload a picture the person adds to the chat, or import one from a public link.</p>
</div>

<div class="card" id="rest">
    <h2>3. Any other tool (REST API)</h2>
    <p>Programs and assistants that can make HTTP requests use the API directly: <code><?= View::e($apiUrl) ?></code>, description <code><?= View::e($openapiUrl) ?></code>,
        header <code>Authorization: Bearer &lt;key&gt;</code>. This is what "Copy prompt" on Access keys gives an assistant.</p>
    <p class="help">Claude in a normal chat (without the connector) needs inc.si on the allowed domains: Settings → Capabilities.</p>
</div>
