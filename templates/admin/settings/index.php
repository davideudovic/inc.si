<?php use App\Core\{View, Csrf};
use App\Http\Controllers\SettingsController as SC;
$now = new DateTimeImmutable('now', new DateTimeZone($s['timezone'] ?: 'UTC'));
$sel = fn($a, $b) => (string) $a === (string) $b ? 'selected' : '';
?>
<div class="page-head"><h1>Settings</h1></div>
<nav class="tabs">
    <?php foreach (SC::TABS as $k => $l): ?><a href="?tab=<?= $k ?>" class="<?= $tab === $k ? 'is-active' : '' ?>"><?= View::e($l) ?></a><?php endforeach; ?>
</nav>

<form method="post" action="<?= View::e($base) ?>settings/save" class="card settings-form">
    <?= Csrf::field() ?>
    <input type="hidden" name="tab" value="<?= View::e($tab) ?>">

<?php if ($tab === 'general'): ?>
    <div class="grid-2">
        <label class="field"><span>Site name</span><input type="text" name="site_name" value="<?= View::e($s['site_name']) ?>" required></label>
        <label class="field"><span>Tagline</span><input type="text" name="site_tagline" value="<?= View::e($s['site_tagline']) ?>"></label>
    </div>
    <label class="field"><span>Site URL</span><input type="url" name="site_url" value="<?= View::e($s['site_url']) ?>" required>
        <p class="help">Used for canonical URLs, sitemap and social sharing. Must be the final production domain.</p></label>
    <label class="field">
        <span>Homepage</span>
        <select name="homepage_content_id">
            <option value="">- Latest posts -</option>
            <?php $grp = null; foreach ($pages as $p):
                if ($grp !== $p['category']) { if ($grp !== null) echo '</optgroup>'; $grp = $p['category']; echo '<optgroup label="' . View::e($grp) . '">'; } ?>
                <option value="<?= (int) $p['id'] ?>" <?= $sel($s['homepage_content_id'], $p['id']) ?>><?= View::e($p['title']) ?> (<?= View::e($p['path']) ?>)</option>
            <?php endforeach; if ($grp !== null) echo '</optgroup>'; ?>
        </select>
        <p class="help">Only published content is listed. Its own URL will 301-redirect to <code>/</code> to avoid duplicate content.</p>
    </label>
    <div class="grid-2">
        <label class="field"><span>Posts per page</span><input type="number" name="posts_per_page" min="1" max="100" value="<?= (int) $s['posts_per_page'] ?>"></label>
        <label class="field"><span>Contact email</span><input type="email" name="contact_email" value="<?= View::e($s['contact_email']) ?>"><p class="help">Public contact address. Form messages go to the recipients in <a href="<?= View::e($base) ?>forms/settings/">Forms &gt; Settings</a>.</p></label>
    </div>
    <label class="field"><span>Testing password</span><input type="text" name="testing_password" value="<?= View::e($testingPassword) ?>" class="mono" autocomplete="off" spellcheck="false" maxlength="200">
        <p class="help">Opens every page in the testing section (<a href="/test" target="_blank" rel="noopener"><code>/test</code></a>). <?= $testingPassword === '' ? '<strong>Not set: only signed-in admin users can open them.</strong>' : 'Empty = only signed-in admin users can open them.' ?> After a change everyone has to enter the new password.</p></label>

<?php elseif ($tab === 'localization'): ?>
    <div class="grid-2">
        <label class="field"><span>Site language</span>
            <select name="site_language"><?php foreach (SC::LANGUAGES as $c => $l): ?><option value="<?= $c ?>" <?= $sel($s['site_language'], $c) ?>><?= View::e($l) ?> (<?= $c ?>)</option><?php endforeach; ?></select>
            <p class="help">Sets <code>&lt;html lang&gt;</code> and <code>og:locale</code>.</p></label>
        <label class="field"><span>Timezone</span>
            <select name="timezone"><?php foreach ($timezones as $tz): ?><option <?= $sel($s['timezone'], $tz) ?>><?= View::e($tz) ?></option><?php endforeach; ?></select></label>
    </div>
    <div class="grid-2">
        <label class="field"><span>Date format</span>
            <select name="date_format"><?php foreach (SC::DATE_FORMATS as $f): ?><option value="<?= View::e($f) ?>" <?= $sel($s['date_format'], $f) ?>><?= View::e($now->format($f)) ?>  -  <?= View::e($f) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Time format</span>
            <select name="time_format"><?php foreach (SC::TIME_FORMATS as $f): ?><option value="<?= View::e($f) ?>" <?= $sel($s['time_format'], $f) ?>><?= View::e($now->format($f)) ?></option><?php endforeach; ?></select></label>
    </div>
    <div class="grid-3">
        <label class="field"><span>Decimal separator</span>
            <select name="decimal_separator" data-num="dec"><option value="," <?= $sel($s['decimal_separator'], ',') ?>>Comma ( , )</option><option value="." <?= $sel($s['decimal_separator'], '.') ?>>Dot ( . )</option></select></label>
        <label class="field"><span>Thousands separator</span>
            <select name="thousands_separator" data-num="thou">
                <option value="." <?= $sel($s['thousands_separator'], '.') ?>>Dot ( . )</option>
                <option value="," <?= $sel($s['thousands_separator'], ',') ?>>Comma ( , )</option>
                <option value="space" <?= $sel($s['thousands_separator'], ' ') ?>>Space</option>
                <option value="" <?= $sel($s['thousands_separator'], '') ?>>None</option>
            </select></label>
        <label class="field"><span>Currency</span>
            <select name="currency"><?php foreach (SC::CURRENCIES as $c): ?><option <?= $sel($s['currency'], $c) ?>><?= $c ?></option><?php endforeach; ?></select></label>
    </div>
    <p class="muted">Preview: <strong data-num-preview>1.234.567,89</strong></p>

<?php elseif ($tab === 'seo'): ?>
    <label class="check warn-check"><input type="checkbox" name="discourage_indexing" value="1" <?= $s['discourage_indexing'] === '1' ? 'checked' : '' ?>>
        <strong>Hide the whole site from search engines</strong> - use on staging; never leave on in production</label>
    <label class="field"><span>Title template</span><input type="text" name="title_template" value="<?= View::e($s['title_template']) ?>" class="mono">
        <p class="help">Placeholders: <code>{title}</code>, <code>{site}</code>, <code>{tagline}</code>. Used when content has no own meta title.</p></label>
    <label class="field"><span>Default meta description</span><textarea name="default_meta_description" rows="2" maxlength="300"><?= View::e($s['default_meta_description']) ?></textarea></label>
    <div class="grid-2">
        <div class="field"><span class="label">Default social image (Open Graph)</span>
            <?php $fieldName = 'default_og_media_id'; $media = $ogImage; $fieldHelp = 'Recommended 1200×630 px.'; include __DIR__ . '/../partials/media-field.php'; ?></div>
        <div class="field"><span class="label">Organization logo (structured data)</span>
            <?php $fieldName = 'org_logo_media_id'; $media = $orgLogo; $fieldHelp = 'Shown by Google in the knowledge panel.'; include __DIR__ . '/../partials/media-field.php'; ?></div>
    </div>
    <label class="field"><span>Organization name</span><input type="text" name="org_name" value="<?= View::e($s['org_name']) ?>"></label>
    <p class="help" style="margin:-6px 0 12px">Used for Google structured data (FinancialService / Organization) on every page.</p>
    <div class="grid-3">
        <label class="field"><span>Street</span><input type="text" name="org_street" value="<?= View::e($s['org_street']) ?>"></label>
        <label class="field"><span>Postcode</span><input type="text" name="org_postcode" value="<?= View::e($s['org_postcode']) ?>"></label>
        <label class="field"><span>City</span><input type="text" name="org_city" value="<?= View::e($s['org_city']) ?>"></label>
    </div>
    <div class="grid-3">
        <label class="field"><span>Country (ISO code)</span><input type="text" name="org_country" value="<?= View::e($s['org_country']) ?>" maxlength="2"></label>
        <label class="field"><span>Phone</span><input type="text" name="org_phone" value="<?= View::e($s['org_phone']) ?>"></label>
        <label class="field"><span>Email</span><input type="email" name="org_email" value="<?= View::e($s['org_email']) ?>"></label>
    </div>
    <div class="grid-2">
        <label class="field"><span>Licence</span><input type="text" name="org_license" value="<?= View::e($s['org_license']) ?>"></label>
        <label class="field"><span>Founded (year)</span><input type="text" name="org_founded" value="<?= View::e($s['org_founded']) ?>" maxlength="4"></label>
    </div>
    <label class="field"><span>Social profiles</span><textarea name="social_profiles" rows="3" class="mono" placeholder="https://www.linkedin.com/company/…"><?= View::e($s['social_profiles']) ?></textarea>
        <p class="help">One URL per line - added to Organization schema (sameAs).</p></label>
    <h2>Sitemap &amp; robots.txt</h2>
    <label class="check"><input type="checkbox" name="sitemap_enabled" value="1" <?= $s['sitemap_enabled'] === '1' ? 'checked' : '' ?>> Generate XML sitemap at <a href="/sitemap.xml" target="_blank" rel="noopener"><code>/sitemap.xml</code></a></label>
    <p class="help">Lists published pages that can be indexed: their category has "Include in XML sitemap" on, they are not noindex and their canonical URL doesn't point elsewhere. Category pages (/novice, /izobrazevalno, ...) are included; testing sections never are. Off = /sitemap.xml returns 404.</p>
    <label class="field"><span>Extra robots.txt rules</span><textarea name="robots_txt_extra" rows="3" class="mono" placeholder="Disallow: /private/"><?= View::e($s['robots_txt_extra']) ?></textarea>
        <p class="help">Added to <a href="/robots.txt" target="_blank" rel="noopener"><code>/robots.txt</code></a> for all crawlers, one rule per line. The admin path is never listed there (that would reveal it). While "Hide the whole site" is on, robots.txt blocks everything and names no sitemap.</p></label>
    <label class="field"><span>Security contact</span><input type="email" name="security_email" value="<?= View::e($s['security_email']) ?>" placeholder="spletnastran@inc.si">
        <p class="help">Published in <a href="/.well-known/security.txt" target="_blank" rel="noopener"><code>/.well-known/security.txt</code></a> (RFC 9116): where security researchers report vulnerabilities. Its expiry date renews itself. Empty = no security.txt.</p></label>
    <p class="help">AI assistants: <a href="/llms.txt" target="_blank" rel="noopener"><code>/llms.txt</code></a> summarises the site and lists the indexable pages and the newest 25 articles per category with their meta descriptions. It is built automatically and hidden while "Hide the whole site" is on.</p>

<?php elseif ($tab === 'email'): ?>
    <h2>Sender</h2>
    <div class="grid-3">
        <label class="field"><span>Sender email</span><input type="email" name="mail_from_email" value="<?= View::e($s['mail_from_email']) ?>" required>
            <p class="help">Must be allowed by your mail server (SPF/DKIM for the domain).</p></label>
        <label class="field"><span>Sender name</span><input type="text" name="mail_from_name" value="<?= View::e($s['mail_from_name']) ?>"></label>
        <label class="field"><span>Reply-to <small class="muted">(optional)</small></span><input type="email" name="mail_reply_to" value="<?= View::e($s['mail_reply_to']) ?>"></label>
        <label class="field"><span>Approval notifications</span><input type="text" name="approval_email" value="<?= View::e($s['approval_email']) ?>" placeholder="spletnastran@inc.si">
            <p class="help">Gets an e-mail whenever content from the API waits for approval (changes to published content, page JavaScript, new drafts from keys that may not publish). Several addresses: separate with commas. Empty = no e-mail (the dashboard still lists them).</p></label>
    </div>

    <h2>Sending server</h2>
    <div class="grid-3">
        <label class="field"><span>Method</span>
            <select name="mail_transport">
                <option value="smtp" <?= $sel($s['mail_transport'], 'smtp') ?>>SMTP server (recommended)</option>
                <option value="mail" <?= $sel($s['mail_transport'], 'mail') ?>>PHP mail() of the hosting</option>
            </select></label>
        <label class="field"><span>SMTP server</span><input type="text" name="smtp_host" value="<?= View::e($s['smtp_host']) ?>" class="mono" placeholder="smtp.office365.com"></label>
        <div class="grid-2" style="gap:0 12px">
            <label class="field"><span>Port</span><input type="number" name="smtp_port" value="<?= (int) $s['smtp_port'] ?>" min="1" max="65535"></label>
            <label class="field"><span>Encryption</span>
                <select name="smtp_encryption">
                    <?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'None (local only)'] as $v => $l): ?>
                        <option value="<?= $v ?>" <?= $sel($s['smtp_encryption'], $v) ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select></label>
        </div>
    </div>
    <div class="grid-2">
        <label class="field"><span>Username</span><input type="text" name="smtp_username" value="<?= View::e($s['smtp_username']) ?>" autocomplete="off" placeholder="Empty = no authentication"></label>
        <label class="field"><span>Password</span><input type="password" name="smtp_password" autocomplete="new-password" placeholder="<?= $hasPassword ? '•••••••• saved (leave empty to keep)' : 'Not set' ?>">
            <?php if ($hasPassword): ?><label class="check" style="margin-top:6px"><input type="checkbox" name="smtp_password_clear" value="1"> Remove saved password</label><?php endif; ?>
            <p class="help">Stored encrypted; never shown again.</p></label>
    </div>
    <p class="help">Local development: DDEV Mailpit at <code>127.0.0.1:1025</code>, no encryption. Open it with <code>ddev mailpit</code>. Microsoft 365: <code>smtp.office365.com</code>, 587, STARTTLS. Google Workspace: <code>smtp.gmail.com</code>, 587, STARTTLS (app password).</p>

    <p class="help">Form recipients, thank-you page, confirmation e-mail, retention and the central lead system are in <a href="<?= View::e($base) ?>forms/settings/">Forms &gt; Settings</a>.</p>

<?php elseif ($tab === 'integrations'): ?>
    <div class="grid-2">
        <label class="field"><span>Google Search Console verification</span><input type="text" name="google_site_verification" value="<?= View::e($s['google_site_verification']) ?>" class="mono">
            <p class="help">Paste the token or the whole &lt;meta&gt; tag.</p></label>
        <label class="field"><span>Bing Webmaster verification</span><input type="text" name="bing_site_verification" value="<?= View::e($s['bing_site_verification']) ?>" class="mono"></label>
    </div>
    <?php
    // IDs made only of 0/X are placeholders (localhost): nothing loads, events are logged to the browser console.
    $ph = static fn(string $k) => \App\Core\Tracking::isPlaceholder((string) $s[$k]) ? ' <span class="badge badge-warn">placeholder</span>' : '';
    $tf = static fn(string $k, string $label, string $placeholder, string $help = '') =>
        '<label class="field"><span>' . $label . $ph($k) . '</span><input type="text" name="' . $k . '" value="' . View::e($s[$k]) . '" class="mono" placeholder="' . $placeholder . '">'
        . ($help !== '' ? '<p class="help">' . $help . '</p>' : '') . '</label>';
    ?>
    <h2>Analytics</h2>
    <p class="help">Category <strong>Analitični</strong> in the cookie notice.</p>
    <div class="grid-2">
        <?= $tf('ga4_measurement_id', 'Google Analytics 4 ID', 'G-XXXXXXXXXX', 'Admin → Data streams → Measurement ID.') ?>
        <?= $tf('gtm_container_id', 'Google Tag Manager ID', 'GTM-XXXXXXX', 'Optional. Loads after any consent and receives the consent state. Don\'t also put GA4 or the pixels in GTM, or hits are counted twice.') ?>
    </div>

    <h2>Advertising</h2>
    <p class="help">Category <strong>Oglaševalski</strong>: loads only when the visitor allows marketing cookies.</p>
    <div class="grid-2">
        <?= $tf('meta_pixel_id', 'Meta (Facebook) Pixel ID', '123456789012345', 'Events Manager → Data sources → Pixel ID. Sends PageView, Lead and Contact.') ?>
        <div></div>
        <?= $tf('google_ads_id', 'Google Ads tag ID', 'AW-1234567890', 'Google Ads → Goals → Conversions → Tag setup.') ?>
        <?= $tf('google_ads_lead_label', 'Google Ads lead conversion label', 'AbCdEfGhIjKlMnOp', 'The part after the slash in <code>send_to: AW-…/<strong>label</strong></code>.') ?>
        <?= $tf('linkedin_partner_id', 'LinkedIn Insight Tag partner ID', '1234567', 'Campaign Manager → Analyze → Insight Tag.') ?>
        <?= $tf('linkedin_lead_conversion_id', 'LinkedIn lead conversion ID', '12345678', 'Conversion tracking → a conversion with method "Event-specific".') ?>
        <?= $tf('uet_tag_id', 'Microsoft Ads UET tag ID', '123456789', 'Microsoft Ads → Tools → UET tag. Lead = event <code>submit_lead_form</code>.') ?>
    </div>

    <h2>Live market data</h2>
    <div class="grid-2">
        <?= $tf('fred_api_key', 'FRED API key (optional)', '32 characters', 'Free at fred.stlouisfed.org → My Account → API Keys. Only used as the S&amp;P 500 fallback when graf.incrementum.si is down. Status on the Dashboard.') ?>
    </div>

    <h2 id="ai-assistants">AI assistants (Claude, ChatGPT)</h2>
    <p class="help">Create a key in <a href="<?= View::e($base) ?>api/">API → Assistants &amp; keys</a>, copy the message it shows and paste it into a new chat with the assistant. For ChatGPT the same page shows how to set up your own GPT.</p>

    <h2>What is tracked</h2>
    <ul class="help">
        <li><strong>Form sent</strong> (contact forms): GA4 <code>generate_lead</code>, Google Ads conversion, Meta <code>Lead</code>, LinkedIn conversion, Microsoft <code>submit_lead_form</code>. Fires on the thank-you message or the thank-you page.</li>
        <li><strong>Phone / e-mail click</strong>: GA4 <code>contact_click</code>, Meta <code>Contact</code>, Microsoft <code>contact</code>.</li>
        <li><strong>Calculator used</strong>: GA4 <code>calculator_use</code> (once per calculator per page view).</li>
        <li><strong>Marked buttons</strong>: any element with <code>data-track="name"</code> sends GA4 <code>cta_click</code>. Outbound links, downloads and scrolling come from GA4 enhanced measurement.</li>
        <li>Every event is also pushed to <code>dataLayer</code> as <code>inc_*</code> for Tag Manager. Nothing loads in the editor preview. Placeholder IDs never load a script; with <code>APP_DEBUG=1</code> every event is logged to the browser console.</li>
    </ul>

<?php elseif ($tab === 'media'): ?>
    <h2>Uploaded images</h2>
    <label class="check"><input type="checkbox" name="image_optimize" value="1" <?= $s['image_optimize'] !== '0' ? 'checked' : '' ?>> Make images web-ready on upload</label>
    <p class="help">JPG and PNG are converted to WebP and scaled down to the maximum width (tall images to twice that height). The smaller file is kept. GIF and AVIF stay as they are. Older files: <code>php bin/optimize-images.php</code>.</p>
    <div class="grid-2">
        <label class="field"><span>Maximum width (px)</span><input type="number" name="image_max_width" min="400" max="4000" step="10" value="<?= View::e($s['image_max_width']) ?>"><p class="help">1600 is sharp on full-width content. 400 to 4000.</p></label>
        <label class="field"><span>WebP quality</span><input type="number" name="image_quality" min="50" max="95" value="<?= View::e($s['image_quality']) ?>"><p class="help">82 is a good balance of size and sharpness. 50 to 95.</p></label>
    </div>

<?php elseif ($tab === 'ips'): $myIp = (string) ($_SERVER['REMOTE_ADDR'] ?? ''); ?>
    <p class="help">One address or range per line, e.g. <code>213.172.234.77</code>, <code>213.172.234.0/24</code> or an IPv6 address. Add a note after <code>#</code>.
        Your current address: <code class="mono"><?= View::e($myIp) ?></code><?php if (\App\Core\IpRules::isNoTrack()): ?> <span class="badge">notrack</span><?php endif; ?>
        (behind Cloudflare this is the visitor's real address).</p>
    <label class="field"><span>Notrack IPs</span><textarea name="notrack_ips" rows="5" class="mono" placeholder="213.172.234.77 # pisarna"><?= View::e($s['notrack_ips']) ?></textarea>
        <p class="help">Where we work from. Visits from these addresses are not counted in Statistics (views, visitors, time on page, active users, bots), are not written to the 404 log, and no tracker loads: GA4, Tag Manager, Meta Pixel, Google Ads, LinkedIn and Microsoft get no page views or events. Forms still work and their submissions are stored and sent as usual.</p></label>
    <label class="field"><span>Blacklisted IPs</span><textarea name="blacklist_ips" rows="5" class="mono" placeholder="203.0.113.5 # spam"><?= View::e($s['blacklist_ips']) ?></textarea>
        <p class="help">No access to the site: every page, the admin and the API answer "403 Dostop ni mogoč". Your own address can not be added. Blocking whole countries or large attacks is better done in Cloudflare (Security → WAF).</p></label>

<?php else: ?>
    <label class="check"><input type="checkbox" name="log_404" value="1" <?= $s['log_404'] === '1' ? 'checked' : '' ?>> Record URLs that return 404</label>
    <label class="field"><span>Ignore patterns</span><textarea name="log_404_ignore" rows="6" class="mono"><?= View::e($s['log_404_ignore']) ?></textarea>
        <p class="help">One per line, <code>*</code> = anything. Filters out bot noise like WordPress/PHP probes.</p></label>
    <label class="field"><span>Gone patterns (410)</span><textarea name="gone_patterns" rows="4" class="mono"><?= View::e($s['gone_patterns']) ?></textarea>
        <p class="help">URLs removed on purpose, e.g. old WordPress tag and date archives. They answer <strong>410 Gone</strong> (search engines drop them faster than a 404) and are not written to the 404 log.
            One per line, <code>*</code> = anything, <code>[0-9]</code> = one digit. A published page or a redirect for the same URL always wins, so add a redirect in Redirects for a single exception.</p></label>
<?php endif; ?>

    <div class="form-actions"><button class="btn btn-primary">Save settings</button></div>
</form>

<?php if ($tab === 'email'): ?>
<form method="post" action="<?= View::e($base) ?>settings/test-email" class="card" style="display:flex;justify-content:space-between;align-items:center;gap:16px">
    <?= Csrf::field() ?>
    <p style="margin:0">Send a test message to <strong><?= View::e($user['email']) ?></strong> with the <em>saved</em> settings.</p>
    <button class="btn btn-secondary">Send test email</button>
</form>

<div class="card">
    <h2>Recent form submissions</h2>
    <?php if (!$submissions): ?>
        <p class="muted">No submissions yet.</p>
    <?php else: ?>
    <table class="table">
        <thead><tr><th>Received</th><th>Form</th><th>From</th><th>Status</th><th>Details</th></tr></thead>
        <tbody>
        <?php foreach ($submissions as $sub): $d = json_decode($sub['data'], true) ?: []; ?>
            <tr>
                <td class="small"><?= View::e(\App\Core\Format::date($sub['created_at'], true)) ?></td>
                <td><?= View::e($sub['form']) ?><div class="muted small mono"><?= View::e($sub['page']) ?></div></td>
                <td><?= View::e($d['ime'] ?? $d['name'] ?? '-') ?><div class="muted small"><?= View::e($d['email'] ?? $d['telefon'] ?? '') ?></div></td>
                <td><?php $b = ['sent' => ['badge-success', 'Emailed'], 'failed' => ['badge-warn', 'Email failed'], 'spam' => ['', 'Spam']][$sub['mail_status']]; ?>
                    <span class="badge <?= $b[0] ?>" title="<?= View::e($sub['mail_error']) ?>"><?= $b[1] ?></span></td>
                <td><details><summary class="small">Show</summary><dl class="meta-list small" style="margin-top:6px">
                    <?php foreach ($d as $k => $v): ?><dt><?= View::e($k) ?></dt><dd><?= nl2br(View::e($v)) ?></dd><?php endforeach; ?>
                    <?php if ($sub['mail_error']): ?><dt>Error</dt><dd><?= View::e($sub['mail_error']) ?></dd><?php endif; ?>
                </dl></details></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p class="help">Failed emails are still stored here, so no lead is lost. Contact these visitors manually.</p>
    <?php endif; ?>
</div>
<?php endif; ?>
