<?php use App\Core\{View, Icons};
/**
 * Author contact links (only for authors "Available to contact"). Expects $contactLinks from AuthorContact::links();
 * $contactCompact = true: icons only (author box under articles), otherwise icon + text (profile page).
 */
if (!$contactLinks) return; $compact = !empty($contactCompact); ?>
<ul class="contact-list<?= $compact ? ' contact-list--icons' : '' ?>">
    <?php foreach ($contactLinks as $l): ?>
    <li><a href="<?= View::e($l['href']) ?>" data-contact="<?= View::e($l['key']) ?>"<?= $l['external'] ? ' target="_blank" rel="noopener"' : '' ?> aria-label="<?= View::e($l['aria']) ?>"<?= $compact ? ' title="' . View::e($l['text']) . '"' : '' ?>><?= Icons::svg($l['icon'], 20) ?><?php if (!$compact): ?><span><?= View::e($l['text']) ?></span><?php endif; ?></a></li>
    <?php endforeach; ?>
</ul>
