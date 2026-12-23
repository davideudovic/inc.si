<?php
/** Public layout: head (SEO + JSON-LD), header with navigation, footer, cookie banner. */
use App\Core\View;
use App\Core\Icons;
use App\Cms\MediaLibrary;

$header = $parts['header'] ?? null;
$footer = $parts['footer'] ?? null;
$cookie = $parts['cookie-notice'] ?? null;
$hd = $header['data'] ?? [];
$locales = ['sl' => 'sl_SI', 'en' => 'en_US', 'de' => 'de_DE', 'hr' => 'hr_HR', 'sr' => 'sr_RS', 'bs' => 'bs_BA', 'it' => 'it_IT', 'hu' => 'hu_HU', 'fr' => 'fr_FR', 'es' => 'es_ES'];
$og = $ogImage ?? ($s['default_og_media_id'] ? MediaLibrary::find((int) $s['default_og_media_id']) : null);
$siteUrl = rtrim($s['site_url'], '/');
$asset = static fn(string $p) => $p . '?v=' . @filemtime(BASE_PATH . '/public' . $p);

// Navigation: the "Menu" template (an HTML list) - see App\Cms\Menu.
$nav = !empty($parts['menu']['body']) ? \App\Cms\Menu::parse((string) $parts['menu']['body']) : [];
// Current page: same path and same filter (e.g. /objave?vrsta=novice is not /objave); paging and utm_ are ignored.
$isCurrent = static function (string $url) use ($currentPath): bool {
    if ($url === '' || str_contains($url, '#') || rtrim(parse_url($url, PHP_URL_PATH) ?: '', '/') !== rtrim($currentPath, '/')) return false;
    parse_str((string) parse_url($url, PHP_URL_QUERY), $want);
    $have = array_filter($_GET, fn($k) => $k !== 'stran' && !str_starts_with((string) $k, 'utm_'), ARRAY_FILTER_USE_KEY);
    ksort($want); ksort($have);
    return $want == $have;
};
$logoMedia = !empty($hd['logo_media_id']) ? MediaLibrary::find((int) $hd['logo_media_id']) : null;
?>
<!doctype html>
<html lang="<?= View::e($s['site_language']) ?>">
<head>
    <meta charset="utf-8">
    <script>document.documentElement.classList.add('js')</script><?php /* menu stays hidden until site.js has fitted it (no jumping on load) */ ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= View::e($title) ?></title>
    <?php if ($description): ?><meta name="description" content="<?= View::e($description) ?>"><?php endif; ?>
    <?php if ($canonical && !$noindex): ?><link rel="canonical" href="<?= View::e($canonical) ?>"><?php endif; ?>
    <meta name="robots" content="<?= $noindex ? 'noindex, nofollow' : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1' ?>">
    <?php if ($s['google_site_verification']): ?><meta name="google-site-verification" content="<?= View::e($s['google_site_verification']) ?>"><?php endif; ?>
    <?php if ($s['bing_site_verification']): ?><meta name="msvalidate.01" content="<?= View::e($s['bing_site_verification']) ?>"><?php endif; ?>
    <meta property="og:title" content="<?= View::e($ogTitle) ?>">
    <?php if ($description): ?><meta property="og:description" content="<?= View::e($description) ?>"><?php endif; ?>
    <?php if ($canonical): ?><meta property="og:url" content="<?= View::e($canonical) ?>"><?php endif; ?>
    <meta property="og:type" content="<?= View::e($ogType) ?>">
    <meta property="og:site_name" content="<?= View::e($s['site_name']) ?>">
    <meta property="og:locale" content="<?= View::e($locales[$s['site_language']] ?? 'sl_SI') ?>">
    <?php if ($updated): ?><meta property="og:updated_time" content="<?= View::e(date('c', strtotime($updated . ' UTC'))) ?>"><?php endif; ?>
    <?php if ($og): ?>
    <meta property="og:image" content="<?= View::e($siteUrl . $og['path']) ?>">
    <meta property="og:image:width" content="<?= (int) $og['width'] ?>">
    <meta property="og:image:height" content="<?= (int) $og['height'] ?>">
    <?php if ($og['alt'] !== ''): ?><meta property="og:image:alt" content="<?= View::e($og['alt']) ?>"><?php endif; ?>
    <?php endif; ?>
    <meta name="twitter:card" content="<?= $og ? 'summary_large_image' : 'summary' ?>">
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="preload" as="font" type="font/woff2" crossorigin href="/assets/fonts/eb-garamond.woff2">
    <link rel="preload" as="font" type="font/woff2" crossorigin href="/assets/fonts/inter.woff2">
    <link rel="stylesheet" href="<?= $asset('/assets/css/site.css') ?>">
    <?php if (!empty($pageAssets['css'])): ?><link rel="stylesheet" href="<?= View::e($pageAssets['css']) ?>"><?php endif; ?>
    <?php if (!empty($pageAssets['cssInline'])): ?><style><?= $pageAssets['cssInline'] ?></style><?php endif; ?>
    <?php if (!empty($jsonld)): ?><script type="application/ld+json"><?= $jsonld ?></script><?php endif; ?>
</head>
<body>
<a class="skip-link" href="#vsebina">Preskoči na vsebino</a>
<?php if (!empty($item['_preview'])): ?><div class="preview-bar">Predogled – vsebina ni objavljena.</div><?php endif; ?>

<?php
$phone = trim((string) ($hd['phone'] ?? ''));
$tel = $phone !== '' ? 'tel:' . preg_replace('/[^\d+]/', '', str_starts_with($phone, '0') ? '+386' . substr(preg_replace('/\D/', '', $phone), 1) : $phone) : '';
$cta = trim((string) ($hd['cta_label'] ?? '')) !== '' ? ['label' => $hd['cta_label'], 'url' => $hd['cta_url'] ?: '/#kontakt'] : null;
?>
<header class="site-header<?= ($hd['sticky'] ?? '1') === '1' ? ' is-sticky' : '' ?>" data-site-header>
    <div class="site-header-inner">
        <a href="/" class="site-logo"><img src="<?= View::e($logoMedia['path'] ?? '/assets/brand/inc-si-icon.svg') ?>" alt="<?= View::e($s['site_name']) ?> – domov"
            width="<?= (int) ($logoMedia['width'] ?? 554) ?>" height="<?= (int) ($logoMedia['height'] ?? 434) ?>"></a>

        <?php if ($nav): ?>
        <nav class="site-nav" id="site-nav" aria-label="Glavni meni">
            <ul class="nav-list">
            <?php foreach ($nav as $i => $n): ?>
                <?php if ($n['children']): $childCurrent = array_filter($n['children'], fn($c) => $isCurrent($c['url'])); ?>
                <li class="nav-item has-children">
                    <button type="button" class="nav-link" aria-expanded="false" aria-controls="nav-sub-<?= $i ?>"<?= $childCurrent ? ' aria-current="true"' : '' ?>><?= View::e($n['label']) ?><?= Icons::svg('chevron-down', 16, null, 'nav-chevron') ?></button>
                    <ul class="nav-sub" id="nav-sub-<?= $i ?>">
                        <?php if ($n['url'] !== ''): ?><li><a href="<?= View::e($n['url']) ?>"<?= $isCurrent($n['url']) ? ' aria-current="page"' : '' ?>><?= View::e($n['label']) ?> – pregled</a></li><?php endif; ?>
                        <?php foreach ($n['children'] as $c): ?>
                            <li><a href="<?= View::e($c['url']) ?>"<?= $isCurrent($c['url']) ? ' aria-current="page"' : '' ?>><?= View::e($c['label']) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </li>
                <?php else: ?>
                <li class="nav-item"><a class="nav-link" href="<?= View::e($n['url']) ?>"<?= $isCurrent($n['url']) ? ' aria-current="page"' : '' ?>><?= View::e($n['label']) ?></a></li>
                <?php endif; ?>
            <?php endforeach; ?>
                <?php /* Desktop: items that don't fit in the row move here (site.js). */ ?>
                <li class="nav-item has-children nav-more" hidden>
                    <button type="button" class="nav-link" aria-expanded="false" aria-controls="nav-more">Več<?= Icons::svg('chevron-down', 16, null, 'nav-chevron') ?></button>
                    <ul class="nav-sub nav-sub--end" id="nav-more"></ul>
                </li>
            </ul>
            <?php if ($cta || $phone): ?>
            <div class="nav-extra">
                <?php if ($cta): ?><a class="btn btn-primary" href="<?= View::e($cta['url']) ?>"><?= View::e($cta['label']) ?></a><?php endif; ?>
                <?php if ($phone): ?><a class="nav-extra-phone" href="<?= View::e($tel) ?>"><?= Icons::svg('phone', 20) ?><span><small>Pokličite nas</small><?= View::e($phone) ?></span></a><?php endif; ?>
                <p class="nav-extra-note"><?= Icons::svg('shield-check', 16) ?>Reguliran ponudnik pod nadzorom ATVP</p>
            </div>
            <?php endif; ?>
        </nav>
        <?php endif; ?>

        <div class="header-actions">
            <?php /* A link without JS; site.js turns it into a button that opens the search bar below the header row. */ ?>
            <a class="header-search" href="/iskanje" aria-label="Iskanje" data-search-toggle><?= Icons::svg('search', 20) ?></a>
            <?php if ($phone): ?><a class="header-phone" href="<?= View::e($tel) ?>" aria-label="Pokličite <?= View::e($phone) ?>"><?= Icons::svg('phone', 20) ?><span><?= View::e($phone) ?></span></a><?php endif; ?>
            <?php if ($cta): ?><a class="btn btn-primary header-cta" href="<?= View::e($cta['url']) ?>"><?= View::e($cta['label']) ?></a><?php endif; ?>
            <?php if ($nav): ?><button type="button" class="nav-toggle" aria-expanded="false" aria-controls="site-nav"><span class="nav-toggle-bars" aria-hidden="true"></span><span class="nav-toggle-label">Meni</span></button><?php endif; ?>
        </div>
    </div>
    <div class="site-search" id="site-search" hidden>
        <form class="search-form" action="/iskanje" method="get" role="search">
            <label class="visually-hidden" for="site-search-q">Iskani pojem</label>
            <input type="search" id="site-search-q" name="q" maxlength="<?= \App\Cms\Search::MAX_QUERY ?>" placeholder="Kaj iščete?" autocomplete="off" enterkeyhint="search">
            <button type="submit" class="btn btn-primary"><?= Icons::svg('search', 20) ?><span>Išči</span></button>
            <button type="button" class="site-search-close" aria-label="Zapri iskanje" data-search-close><?= Icons::svg('x', 24) ?></button>
        </form>
    </div>
    <?= $header['body'] ?? '' ?>
</header>

<main class="site-main" id="vsebina" tabindex="-1"<?= !empty($pageId) ? ' data-page="' . (int) $pageId . '"' : '' ?>>
    <?php if (!empty($crumbs) && empty($crumbsInArticle)): ?><?php include __DIR__ . '/partials/breadcrumbs.php'; ?><?php endif; ?>
    <?= $content ?>
</main>

<?php if ($footer || !empty($newsletter)): ?><footer class="site-footer">
    <?php if (!empty($newsletter)): ?><div class="footer-newsletter" role="region" aria-label="Prijava na e-novice"><div class="footer-newsletter-inner"><?= $newsletter ?></div></div><?php endif; ?>
    <?php if ($footer): ?><div class="site-footer-inner"><?= $footer['body'] ?></div><?php endif; ?>
</footer><?php endif; ?>

<?php
$cd = $cookie['data'] ?? [];
$tracking = \App\Core\Tracking::config($s);
$noTrack = \App\Core\IpRules::isNoTrack(); // Settings → IPs → Notrack: our offices
if ($noTrack) { // every tracker behaves like a placeholder: no script loads, no event is sent
    foreach ($tracking['trackers'] as &$t) { $t['dry'] = true; }
    unset($t);
}
$blocksAnalytics = ($cd['blocks_analytics'] ?? '1') === '1';
$consentCfg = $tracking + ['blocksAnalytics' => $blocksAnalytics, 'disabled' => !$cookie, 'preview' => !empty($item['_preview']),
                           'debug' => (bool) \App\Core\Config::get('app.debug'), 'noTrack' => $noTrack];
$policy = !empty($cd['policy_content_id']) ? \App\Core\Database::connection()->query('SELECT path FROM content WHERE id = ' . (int) $cd['policy_content_id'] . " AND status = 'published'")->fetchColumn() : null;
$cats = ['analytics' => ['Analitični', $cd['analytics_text'] ?? 'Statistika obiska.'], 'marketing' => ['Oglaševalski', $cd['marketing_text'] ?? 'Merjenje uspešnosti oglasov.']];
?>
<div class="cookie-banner cookie-banner--<?= View::e($cd['position'] ?? 'bottom') ?>" id="cookie-banner" role="dialog" aria-live="polite" aria-label="Piškotki" hidden
     data-config="<?= View::e(json_encode($consentCfg)) ?>">
    <?php if ($cookie): ?>
    <div class="cookie-inner">
        <div class="cookie-text">
            <?= $cookie['body'] ?>
            <?php if ($policy): ?><p><a href="<?= View::e($policy) ?>"><?= View::e($cd['policy_label'] ?? 'Več o piškotkih') ?></a></p><?php endif; ?>
        </div>
        <div class="cookie-actions">
            <button type="button" class="btn btn-muted" data-cookie-prefs aria-expanded="false" aria-controls="cookie-prefs"><?= View::e($cd['settings_label'] ?? 'Nastavitve') ?></button>
            <button type="button" class="btn btn-muted" data-consent="necessary"><?= View::e($cd['reject_label'] ?? 'Zavrnem') ?></button>
            <button type="button" class="btn btn-primary" data-consent="all"><?= View::e($cd['accept_label'] ?? 'Sprejmem') ?></button>
        </div>
    </div>
    <form class="cookie-prefs" id="cookie-prefs" hidden>
        <fieldset>
            <legend class="visually-hidden">Vrste piškotkov</legend>
            <label class="form-check"><input type="checkbox" checked disabled><span><strong>Nujni</strong> Delovanje strani in shranjevanje vaše izbire. Vedno vklopljeni.</span></label>
            <?php foreach ($cats as $k => [$label, $text]): if (!in_array($k, $tracking['categories'], true)) continue; $always = $k === 'analytics' && !$blocksAnalytics; ?>
            <label class="form-check"><input type="checkbox" name="<?= $k ?>" value="1"<?= $always ? ' checked disabled' : '' ?>><span><strong><?= $label ?></strong> <?= View::e($text) ?><?= $always ? ' Vedno vklopljeni.' : '' ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <div class="cookie-actions"><button type="submit" class="btn btn-primary"><?= View::e($cd['save_label'] ?? 'Shrani izbiro') ?></button></div>
    </form>
    <?php endif; ?>
</div>
<?php /* site.js loads these two only on pages with a chart or calculator; the version makes a changed file reach visitors past the 30-day cache. */ ?>
<script src="<?= $asset('/assets/js/site.js') ?>" data-charts="<?= $asset('/assets/js/charts.js') ?>" data-calc="<?= $asset('/assets/js/calc.js') ?>" defer></script>
<?php if (!empty($pageAssets['js'])): ?><script src="<?= View::e($pageAssets['js']) ?>" defer></script><?php endif; ?>
<?php if (!empty($pageAssets['jsInline'])): /* preview: same timing and scope as the saved file (classic, deferred) */ ?><script src="data:text/javascript;base64,<?= base64_encode($pageAssets['jsInline']) ?>" defer></script><?php endif; ?>
</body>
</html>
