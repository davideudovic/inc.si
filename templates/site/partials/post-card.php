<?php use App\Core\{View, Format};
/** Expects $p: title, path, excerpt, published_at, body, image, image_alt; optional category_name (shown on /objave) */
$mins = max(1, (int) round(str_word_count(strip_tags((string) $p['body'])) / 200)); ?>
<article class="post-card">
    <?php if (!empty($p['image'])): ?><img src="<?= View::e($p['image']) ?>" alt="<?= View::e($p['image_alt']) ?>" loading="lazy" width="640" height="360"><?php endif; ?>
    <div class="post-card-body">
        <h3><a href="<?= View::e($p['path']) ?>"><?= View::e($p['title']) ?></a></h3>
        <?php if ($p['excerpt']): ?><p><?= View::e($p['excerpt']) ?></p><?php endif; ?>
        <p class="article-meta"><?php if (!empty($p['category_name'])): ?><span><?= View::e($p['category_name']) ?></span><?php endif; ?><time datetime="<?= View::e(date('c', strtotime($p['published_at'] . ' UTC'))) ?>"><?= View::e(Format::date($p['published_at'])) ?></time><span><?= $mins ?> min branja</span></p>
    </div>
</article>
