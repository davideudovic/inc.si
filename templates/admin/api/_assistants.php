<?php use App\Core\{View, Settings, Config};
/** Steps to connect Claude, ChatGPT and Grok to /mcp. Used in Admin → API → Assistants & keys and Settings → Integrations. */
$site = rtrim((string) Settings::get('site_url'), '/') ?: \App\Http\Controllers\McpController::base();
$mcpUrl = "{$site}/mcp";
$uid = 'mcp-url-' . substr(md5(__FILE__ . ($assistantsId ?? '')), 0, 6);
?>
<p>Each assistant connects with this address. No installation; the person types their access key once on an inc.si page, never into the chat.
    Give people a <strong>permanent key</strong> (<a href="<?= View::e($base) ?>api/#create">create one</a>): a connection stops when its key expires or is revoked.</p>
<div class="api-copy"><input id="<?= $uid ?>" class="mono" type="text" readonly value="<?= View::e($mcpUrl) ?>"><button type="button" class="btn btn-secondary" data-copy="#<?= $uid ?>">Copy</button></div>
<div class="grid-3 align-start assistants">
    <div>
        <h3>Claude</h3>
        <ol class="steps-list">
            <li>claude.ai or the desktop app: Settings → <strong>Connectors</strong> → <strong>Add custom connector</strong>.</li>
            <li>Name <code>inc.si</code>, URL the address above → <strong>Add</strong>.</li>
            <li><strong>Connect</strong>: an inc.si page opens. Paste the access key → <strong>Poveži</strong>.</li>
            <li>In a chat turn on <em>inc.si</em> in the tools menu.</li>
        </ol>
        <p class="help">Team and Enterprise: an owner adds the connector first (Organization settings → Connectors).</p>
    </div>
    <div>
        <h3>ChatGPT</h3>
        <ol class="steps-list">
            <li>Settings → <strong>Apps &amp; Connectors</strong> → Advanced settings → turn on <strong>Developer mode</strong>.</li>
            <li><strong>Create</strong>: name <code>inc.si</code>, MCP server URL the address above, authentication <strong>OAuth</strong>.</li>
            <li>An inc.si page opens. Paste the access key → <strong>Poveži</strong>.</li>
            <li>In a chat: tools menu → <em>Developer mode</em> → <em>inc.si</em>.</li>
        </ol>
        <p class="help">Paid plans. Without Developer mode use a GPT with Actions (<a href="<?= View::e($base) ?>api/#gpt">steps</a>).</p>
    </div>
    <div>
        <h3>Grok</h3>
        <ol class="steps-list">
            <li><strong>grok.com/connectors</strong> → <strong>New Connector</strong> → <strong>Custom</strong>.</li>
            <li>Name <code>inc.si</code>, Remote MCP server URL the address above → <strong>Add Connector</strong>.</li>
            <li>If Grok asks for OAuth details: Client ID <code><?= array_key_first(\App\Cms\OAuth::STATIC_CLIENTS) ?></code>, Client Secret empty,
                Authorization Endpoint <code><?= View::e($site) ?>/oauth/authorize</code>, Token Endpoint <code><?= View::e($site) ?>/oauth/token</code>,
                Scopes <code>mcp</code>, Token Auth Method <strong>none (PKCE)</strong> → <strong>Save &amp; Connect</strong>.</li>
            <li>An inc.si page opens. Paste the access key → <strong>Poveži</strong>.</li>
        </ol>
        <p class="help">If Grok offers an API key or header instead of OAuth: header <code>Authorization</code>, value <code>Bearer &lt;access key&gt;</code>.
            Business and Enterprise: an admin adds it first in console.x.ai → Connectors.</p>
    </div>
</div>
