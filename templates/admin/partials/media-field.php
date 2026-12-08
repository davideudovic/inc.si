<?php
/** Reusable media chooser. Expects: $fieldName, $media (row|null), optional $fieldLabel, $fieldHelp */
use App\Core\View; ?>
<div class="media-field" data-media-field>
    <input type="hidden" name="<?= View::e($fieldName) ?>" value="<?= View::e($media['id'] ?? '') ?>">
    <div class="media-field-preview">
        <?php if ($media): ?><img src="<?= View::e($media['path']) ?>" alt=""><?php else: ?><span class="muted small">No image</span><?php endif; ?>
    </div>
    <div class="media-field-actions">
        <button type="button" class="btn btn-sm btn-secondary" data-media-choose>Choose</button>
        <button type="button" class="btn btn-sm btn-link" data-media-clear <?= $media ? '' : 'hidden' ?>>Remove</button>
    </div>
    <?php if (!empty($fieldHelp)): ?><p class="help"><?= View::e($fieldHelp) ?></p><?php endif; ?>
</div>
