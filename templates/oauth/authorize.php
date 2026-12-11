<?php use App\Core\{View, Csrf, Icons, Format}; ?>
<main class="auth-wrap">
    <div class="auth-card">
        <img class="auth-logo" src="/assets/brand/inc-si-icon.svg" alt="Inc.si" width="554" height="434">
        <p class="eyebrow">Povezava z asistentom</p>
        <?php if ($error): ?>
            <div class="alert alert-error" role="alert"><?= Icons::svg('alert-circle', 20) ?><span><?= View::e($error) ?></span></div>
        <?php endif; ?>
        <?php if ($d): ?>
            <h1 class="auth-title"><?= View::e($d['app']) ?> želi pisati na inc.si</h1>
            <p class="small">Ko potrdite, lahko <strong><?= View::e($d['app']) ?></strong> <span class="muted">(<?= View::e($d['host']) ?>)</span>
                ustvarja in ureja vsebine s pravicami vašega dostopnega ključa. Povezavo lahko kadarkoli prekinete v Admin → API.</p>
            <form method="post" action="/oauth/authorize" novalidate>
                <?= Csrf::field() ?>
                <?php foreach ($d['hidden'] as $k => $v): ?><input type="hidden" name="<?= View::e($k) ?>" value="<?= View::e((string) $v) ?>"><?php endforeach; ?>
                <?php if ($d['admin'] && $d['keys']): ?>
                    <label class="field"><span>Dostopni ključ</span>
                        <select name="key_id">
                            <option value="">Prilepim ključ spodaj</option>
                            <?php foreach ($d['keys'] as $k): ?>
                                <option value="<?= (int) $k['id'] ?>"><?= View::e($k['name']) ?> <?= $k['expires_at'] ? '(velja do ' . View::e(Format::date($k['expires_at'], true)) . ')' : '(trajen)' ?></option>
                            <?php endforeach; ?>
                        </select></label>
                <?php endif; ?>
                <label class="field"><span>Dostopni ključ<?= $d['admin'] && $d['keys'] ? ' (če ga ni na seznamu)' : '' ?></span>
                    <input type="password" name="key" autocomplete="off" placeholder="inc_pk_….inc_sk_…" <?= $d['admin'] && $d['keys'] ? '' : 'required autofocus' ?>>
                    <p class="help">Ključ ste prejeli od skrbnika strani. Za trajno povezavo prosite za trajen ključ: povezava deluje, dokler velja ključ.</p></label>
                <div class="form-actions">
                    <button type="submit" name="deny" value="1" class="btn btn-secondary" formnovalidate>Prekliči</button>
                    <button type="submit" name="allow" value="1" class="btn btn-primary">Poveži</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
    <p class="auth-foot">&copy; <?= date('Y') ?> Inc.si</p>
</main>
