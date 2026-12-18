<?php use App\Core\{View, Csrf, PasswordPolicy};
use App\Cms\AuthorContact;
$isAuthor = $item['role'] === 'author';
$hasPassword = ($item['password_hash'] ?? '') !== '' && !($item['needs_password'] ?? 0); ?>
<div class="page-head">
    <h1><?= View::e($title) ?></h1>
    <a class="btn btn-link" href="<?= View::e($base) ?>users/">← All users</a>
</div>
<form method="post" action="<?= View::e($base) ?>users/save" class="card narrow" autocomplete="off">
    <?= Csrf::field() ?>
    <input type="hidden" name="id" value="<?= View::e($item['id'] ?? '') ?>">
    <div class="grid-2">
        <label class="field"><span>Name</span><input type="text" name="name" maxlength="120" value="<?= View::e($item['name']) ?>"></label>
        <label class="field"><span>Email <small class="muted" data-author-only <?= $isAuthor ? '' : 'hidden' ?>>(optional)</small></span>
            <input type="email" name="email" value="<?= View::e($item['email']) ?>" <?= $isAuthor ? '' : 'required' ?> data-signin-required></label>
    </div>
    <label class="field">
        <span>Role</span>
        <select name="role" data-role-select>
            <?php foreach ($roles as $k => $l): ?><option value="<?= $k ?>" <?= $item['role'] === $k ? 'selected' : '' ?>><?= View::e($l) ?></option><?php endforeach; ?>
        </select>
    </label>
    <div data-signin-only <?= $isAuthor ? 'hidden' : '' ?>>
        <?php if (!$item['id'] || ($item['password_hash'] ?? '') === ''): ?>
        <label class="check"><input type="checkbox" name="send_invite" value="1" data-invite> Send an invitation by e-mail instead of setting a password
            <span class="help">The user signs in with a link that works for <?= \App\Core\LoginLinks::DAYS ?> days and sets the password themselves. After that only the password works.</span></label>
        <?php endif; ?>
        <?php if (!$item['needs_password']): ?>
        <label class="field" data-password-field>
            <span><?= $item['id'] && $hasPassword ? 'New password' : 'Password' ?></span>
            <input type="password" name="password" autocomplete="new-password" minlength="<?= PasswordPolicy::MIN ?>"
                <?= $item['id'] && $hasPassword ? 'placeholder="Leave empty to keep current"' : '' ?>
                <?= $item['id'] && $hasPassword ? '' : 'data-signin-required data-password' ?>>
            <p class="help"><?= View::e(PasswordPolicy::help()) ?></p>
        </label>
        <?php endif; ?>
    </div>
    <label class="check"><input type="checkbox" name="is_active" value="1" <?= $item['is_active'] ? 'checked' : '' ?>> Active <span data-signin-only <?= $isAuthor ? 'hidden' : '' ?>>(can sign in)</span></label>

    <h2 class="h3">Author profile</h2>
    <p class="help">Shown on the public profile page, in the author box under articles and on /avtorji. All optional.</p>
    <label class="field"><span>Title</span><input type="text" name="job_title" maxlength="160" value="<?= View::e($item['job_title']) ?>" placeholder="e.g. Strokovnjak za tehnično analizo"></label>
    <label class="field"><span>Short description</span><textarea name="bio" rows="3" maxlength="600"><?= View::e($item['bio']) ?></textarea>
        <p class="help">1 to 2 sentences (Slovenian). The longer text goes into the profile page body.</p></label>
    <div class="field"><span class="label">Photo</span>
        <?php $fieldName = 'avatar_media_id'; $media = $avatar; $fieldHelp = 'Square or portrait, at least 400 px wide. Without a photo the initials are shown.';
        include __DIR__ . '/../partials/media-field.php'; ?>
    </div>
    <label class="check"><input type="checkbox" name="is_organization" value="1" <?= $item['is_organization'] ? 'checked' : '' ?>> This is the company, not a person (structured data: Organization)</label>
    <?php if ($profile): ?>
        <p>Profile page: <a href="<?= View::e($base) ?>content/<?= (int) $profile['id'] ?>/edit/"><?= View::e($profile['path']) ?></a>
            <?php if ($profile['status'] !== 'published'): ?><span class="badge badge-warn">Draft</span><?php endif; ?></p>
    <?php else: ?>
        <label class="check"><input type="checkbox" name="has_profile" value="1" <?= $item['id'] ? '' : 'checked' ?>> Create a public profile page (category Avtorji, published)</label>
    <?php endif; ?>

    <section class="form-section" id="contact" aria-labelledby="contact-title">
        <h2 class="h3" id="contact-title">Contact</h2>
        <label class="check"><input type="checkbox" name="contact_enabled" value="1" data-contact-toggle <?= !empty($item['contact_enabled']) ? 'checked' : '' ?>> Available to contact
            <span class="help">Readers see the details below on the profile page and in the author box under articles, as links that open the e-mail, phone or app. Switched off, the author is shown discreetly under articles: small photo, name and title only (no short description, no links to the profile or "Vsi članki avtorja in kontakt"); the details are kept.</span></label>
        <?php $contact = AuthorContact::decode($item['contact'] ?? null);
        $patterns = ['phone' => '\\+?[0-9 .\\/\\(\\)\\-]{8,}', 'telegram' => '@[A-Za-z0-9_]{5,32}|\\+?[0-9 .\\/\\(\\)\\-]{8,}', 'x' => '@?[A-Za-z0-9_]{1,15}', 'tiktok' => '(https://(www\\.)?tiktok\\.com/)?@?[A-Za-z0-9_.]{2,24}/?', 'url' => 'https://.+']; ?>
        <div class="contact-fields" data-contact-fields <?= !empty($item['contact_enabled']) ? '' : 'hidden' ?>>
        <div class="grid-2">
            <?php foreach (AuthorContact::CHANNELS as $key => [$label, $kind, , , $placeholder]):
                $type = ['email' => 'email', 'url' => 'url', 'phone' => 'tel', 'telegram' => 'text', 'handle' => 'text', 'tiktok' => 'text'][$kind];
                $pattern = $patterns[$kind === 'handle' ? 'x' : $kind] ?? null; ?>
            <label class="field"><span><?= View::e($label) ?></span>
                <input type="<?= $type ?>" name="contact[<?= $key ?>]" maxlength="300" value="<?= View::e($contact[$key] ?? '') ?>" placeholder="<?= View::e($placeholder) ?>"<?= $pattern ? ' pattern="' . View::e($pattern) . '"' : '' ?>></label>
            <?php endforeach; ?>
        </div>
        <p class="help">All optional. Phone numbers without a country code are Slovenian (031 373 776 = +386 31 373 776). WhatsApp, Viber and Signal open a chat with that number; Telegram takes a number or a @username; TikTok a @username or the profile address. This e-mail is public and separate from the sign-in e-mail.</p>
        </div>
    </section>

    <div class="form-actions"><a class="btn btn-secondary" href="<?= View::e($base) ?>users/">Back to users</a><button class="btn btn-primary">Save user</button></div>
</form>

<?php if ($item['id'] && !$isAuthor): $self = (int) $item['id'] === (int) $user['id']; $open = $link && !$link['closed_at'] && strtotime($link['expires_at'] . ' UTC') > time(); ?>
<div class="card narrow" id="signin">
    <h2>Sign-in link and password</h2>
    <?php if ($item['locked_at']): ?>
        <div class="alert alert-error"><strong>Locked</strong> since <?= View::e(\App\Core\Format::date($item['locked_at'], true)) ?> after <?= \App\Core\AccountLock::MAX ?> failed sign-ins in a row.
            The user got an e-mail with an unlock link. If the failed attempts were not theirs, someone is guessing the password: consider a reset below.
            <form method="post" action="<?= View::e($base) ?>users/<?= (int) $item['id'] ?>/unlock" class="form-actions"><?= Csrf::field() ?><button class="btn btn-primary">Unlock account</button></form></div>
    <?php endif; ?>
    <?php if ($item['needs_password']): ?>
        <p class="small"><?php if ($open): ?>Has not set a password yet. The <?= $link['purpose'] === 'reset' ? 'reset' : 'invitation' ?> link works until <strong><?= View::e(\App\Core\Format::date($link['expires_at'], true)) ?></strong>
            (used <?= (int) $link['uses'] ?>×<?= $link['last_used_at'] ? ', last ' . View::e(\App\Core\Format::date($link['last_used_at'], true)) : '' ?>).
        <?php else: ?><strong>Cannot sign in:</strong> no password was set and the link has expired. Send a new invitation.<?php endif; ?></p>
    <?php else: ?>
        <p class="small">Signs in with e-mail and password<?= $item['password_changed_at'] ? ' (changed ' . View::e(\App\Core\Format::date($item['password_changed_at'], true)) . ')' : '' ?>.
            There is no "forgot password" by e-mail: if the user forgets it, reset it here. The old password stops working at once, the user is signed out everywhere and gets a link valid for <?= \App\Core\LoginLinks::DAYS ?> days to set a new one.</p>
    <?php endif; ?>
    <?php if ($self): ?>
        <p class="small muted">You cannot reset your own password: change it in My account or ask another administrator.</p>
    <?php elseif (!$item['is_active'] || !$item['email']): ?>
        <p class="small muted">Only active users with an e-mail address can get a sign-in link.</p>
    <?php else: ?>
        <form method="post" action="<?= View::e($base) ?>users/<?= (int) $item['id'] ?>/login-link" class="form-actions"><?= Csrf::field() ?>
            <?php if ($item['needs_password']): ?>
                <button class="btn btn-primary" data-confirm-click="Send a new invitation to <?= View::e($item['email']) ?>? Any earlier link stops working.">Send a new invitation</button>
            <?php else: ?>
                <button class="btn btn-danger" data-confirm-click="Reset the password of <?= View::e($item['email']) ?>? The current password stops working at once and the user is signed out; they get a sign-in link by e-mail.">Reset password and send sign-in link</button>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</div>
<?php endif; ?>
