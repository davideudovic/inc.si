<?php use App\Core\{View, Format, Icons};
$url = $canonical; $enc = rawurlencode($url); $t = rawurlencode($item['title']);
$discreet = empty($item['author_contact_enabled']); // not "Available to contact" = shown discreetly
$authorUrl = $discreet ? null : ($item['author_url'] ?? null); // discreet author: no links to the profile ?>
<div class="article-layout<?= $aside ? '' : ' article-layout--single' ?>">
<article class="content">
    <?php if (!empty($crumbs)) include __DIR__ . '/partials/breadcrumbs.php'; ?>
    <header class="article-header">
        <h1 class="page-title"><?= View::e($item['title']) ?></h1>
        <?php if ($item['excerpt']): ?><p class="lead"><?= View::e($item['excerpt']) ?></p><?php endif; ?>
        <p class="article-meta">
            <?php if ($item['author_name']): ?><span><?php if ($authorUrl): ?><a href="<?= View::e($authorUrl) ?>" rel="author"><?= View::e($item['author_name']) ?></a><?php else: ?><?= View::e($item['author_name']) ?><?php endif; ?></span><?php endif; ?>
            <?php if ($item['published_at']): ?><time datetime="<?= View::e(date('c', strtotime($item['published_at'] . ' UTC'))) ?>"><?= View::e(Format::date($item['published_at'])) ?></time><?php endif; ?>
            <span><?= (int) $readingTime ?> min branja</span>
        </p>
    </header>
    <?php if ($featured): ?>
        <figure class="article-hero"><img src="<?= View::e($featured['path']) ?>" alt="<?= View::e($featured['alt']) ?>" width="<?= (int) $featured['width'] ?>" height="<?= (int) $featured['height'] ?>" fetchpriority="high"></figure>
    <?php endif; ?>
    <?php if ($toc): ?>
        <nav class="toc" aria-label="Vsebina članka"><p>Vsebina</p><ol><?php foreach ($toc as $h): ?><li><a href="#<?= View::e($h['id']) ?>"><?= View::e($h['text']) ?></a></li><?php endforeach; ?></ol></nav>
    <?php endif; ?>
    <div class="prose"><?= $body ?></div>
    <div class="feedback" data-vote="<?= (int) $item['id'] ?>" hidden>
        <p class="feedback-label" id="feedback-label"><strong>Vam je bil članek všeč?</strong> <span>Sporočite avtorju:</span></p>
        <div class="feedback-buttons" role="group" aria-labelledby="feedback-label">
            <button type="button" data-vote-value="1" aria-pressed="false" aria-label="Všeč mi je" title="Všeč mi je"><?= Icons::svg('thumb-up', 20) ?></button>
            <button type="button" data-vote-value="-1" aria-pressed="false" aria-label="Ni mi všeč" title="Ni mi všeč"><?= Icons::svg('thumb-down', 20) ?></button>
        </div>
        <p class="feedback-thanks" role="status" aria-live="polite"></p>
    </div>
    <div class="share">
        <p class="share-label" id="share-label">Deli članek</p>
        <ul class="share-list" aria-labelledby="share-label">
            <li><a href="https://www.linkedin.com/sharing/share-offsite/?url=<?= $enc ?>" target="_blank" rel="noopener" aria-label="Deli na LinkedInu" title="LinkedIn"><?= Icons::svg('brand-linkedin', 20) ?></a></li>
            <li><a href="https://www.facebook.com/sharer/sharer.php?u=<?= $enc ?>" target="_blank" rel="noopener" aria-label="Deli na Facebooku" title="Facebook"><?= Icons::svg('brand-facebook', 20) ?></a></li>
            <li><a href="https://twitter.com/intent/tweet?url=<?= $enc ?>&amp;text=<?= $t ?>" target="_blank" rel="noopener" aria-label="Deli na omrežju X" title="X"><?= Icons::svg('brand-x', 20) ?></a></li>
            <li><a href="mailto:?subject=<?= $t ?>&amp;body=<?= $enc ?>" aria-label="Pošlji po e-pošti" title="E-pošta"><?= Icons::svg('mail', 20) ?></a></li>
            <li><button type="button" data-copy-link aria-label="Kopiraj povezavo do članka" title="Kopiraj povezavo"><?= Icons::svg('link', 20) ?></button></li>
        </ul>
    </div>
    <?php if ($item['author_name']): $av = ['name' => $item['author_name'], 'image' => $item['author_image'] ?? null]; $avSize = 'sm'; ?>
    <aside class="author-box<?= $discreet ? ' author-box--discreet' : '' ?>" aria-label="Avtor">
        <?php include __DIR__ . '/partials/author-avatar.php'; ?>
        <div>
            <strong><?php if ($authorUrl): ?><a href="<?= View::e($authorUrl) ?>" rel="author"><?= View::e($item['author_name']) ?></a><?php else: ?><?= View::e($item['author_name']) ?><?php endif; ?></strong>
            <span><?= View::e(($item['author_title'] ?? '') ?: $s['org_name']) ?></span>
            <?php if (!$discreet && !empty($item['author_bio'])): ?><p><?= View::e($item['author_bio']) ?></p><?php endif; ?>
            <?php $contactLinks = \App\Cms\AuthorContact::links(['contact_enabled' => $item['author_contact_enabled'] ?? 0, 'contact' => $item['author_contact'] ?? null]);
            $contactLabelId = null; include __DIR__ . '/partials/author-contact.php'; ?>
            <?php if ($authorUrl): /* shown only for authors "Available to contact" */ ?><a class="more" href="<?= View::e($authorUrl) ?>">Vsi članki avtorja in kontakt</a><?php endif; ?>
        </div>
    </aside>
    <?php endif; ?>
</article>
<?php if ($aside): ?>
<aside class="article-aside" aria-label="Posvet in e-novice"><div class="article-aside-inner"><?= $aside ?></div></aside>
<?php endif; ?>
</div>
<?php if ($related): ?>
<section class="related" aria-labelledby="related-title">
    <div class="content"><p class="eyebrow">Preberite še</p><h2 id="related-title">Sorodni članki</h2></div>
    <div class="post-grid"><?php foreach ($related as $p) include __DIR__ . '/partials/post-card.php'; ?></div>
</section>
<?php endif; ?>
