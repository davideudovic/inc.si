<?php use App\Core\View;
/** Author profile: header from the user record, page body = longer text, then the author's articles. */
$av = $author; $avSize = 'lg'; $contactLinks = \App\Cms\AuthorContact::links($author); $contactCompact = false; ?>
<article class="content">
    <header class="author-hero">
        <?php include __DIR__ . '/partials/author-avatar.php'; ?>
        <div>
            <p class="eyebrow"><?= $author['is_organization'] ? 'Uredništvo' : 'Avtor' ?></p>
            <h1 class="page-title"><?= View::e($author['name']) ?></h1>
            <?php if ($author['job_title']): ?><p class="author-role"><?= View::e($author['job_title']) ?></p><?php endif; ?>
            <?php if ($author['bio']): ?><p class="lead"><?= View::e($author['bio']) ?></p><?php endif; ?>
            <?php if ($contactLinks): ?>
            <section class="author-contact" aria-labelledby="author-contact-title">
                <h2 class="author-contact-title" id="author-contact-title">Kontakt</h2>
                <?php include __DIR__ . '/partials/author-contact.php'; ?>
            </section>
            <?php endif; ?>
        </div>
    </header>
    <?php if (trim(strip_tags($body, '<img><iframe><video>')) !== ''): ?><div class="prose author-about"><?= $body ?></div><?php endif; ?>
    <?php if ($authored['posts']): ?>
    <section class="author-posts" aria-labelledby="author-posts-title">
        <h2 id="author-posts-title"><?= $author['is_organization'] ? 'Objave' : 'Članki avtorja' ?></h2>
        <div class="post-grid"><?php foreach ($authored['posts'] as $p) include __DIR__ . '/partials/post-card.php'; ?></div>
        <?php $page = $authored['page']; $pages = $authored['pages']; $base = $item['path']; include __DIR__ . '/partials/pagination.php'; ?>
    </section>
    <?php endif; ?>
</article>
