<?php use App\Core\{View, Icons};
/**
 * Author contact links as a row of icon buttons (only for authors "Available to contact").
 * Expects $contactLinks from AuthorContact::links(); optional $contactLabelId = id of the element that labels the list.
 */
if (!$contactLinks) return; ?>
<ul class="author-links"<?= !empty($contactLabelId) ? ' aria-labelledby="' . View::e($contactLabelId) . '"' : ' aria-label="Kontakt"' ?>>
    <?php foreach ($contactLinks as $l): ?>
    <li><a href="<?= View::e($l['href']) ?>" data-contact="<?= View::e($l['key']) ?>"<?= $l['external'] ? ' target="_blank" rel="noopener"' : '' ?> aria-label="<?= View::e($l['aria']) ?>" title="<?= View::e($l['text']) ?>"><?= Icons::svg($l['icon'], 20) ?></a></li>
    <?php endforeach; ?>
</ul>
