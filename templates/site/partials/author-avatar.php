<?php use App\Core\View;
/** Round author photo, or initials when there is none. Expects $av: name, image (path|null), optional image_alt; $avSize: 'sm' | 'lg' */
$cls = 'author-avatar' . (($avSize ?? '') === 'lg' ? ' author-avatar--lg' : ''); ?>
<?php if (!empty($av['image'])): ?><img class="<?= $cls ?>" src="<?= View::e($av['image']) ?>" alt="" width="160" height="160" loading="lazy">
<?php else: ?><span class="<?= $cls ?>" aria-hidden="true"><?= View::e(\App\Cms\Authors::initials((string) $av['name'])) ?></span><?php endif;
