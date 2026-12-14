<?php use App\Core\{View, Format, NotFoundLogger};
/** Latest hits of one 404 path (loaded into the row under the path by admin.js). Expects $row, $hits. The buttons submit form#nf-blacklist on the 404 page (no nested forms). */ ?>
<?php if (!$row): ?>
    <p class="muted small">This URL is no longer in the log.</p>
<?php elseif (!$hits): ?>
    <p class="muted small">No single hits kept for this URL. Hits are kept with their IP address for <?= NotFoundLogger::HIT_DAYS ?> days (the latest <?= NotFoundLogger::HITS_PER_PATH ?> per URL); older ones and those before 14. 12. 2026 are only counted.</p>
<?php else: ?>
    <table class="table table-compact hits-table">
        <thead><tr><th>Time</th><th>IP address</th><th class="num" title="All 404s from this address in the last <?= NotFoundLogger::HIT_DAYS ?> days">404s from IP</th><th>Browser / bot</th><th>Referrer</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($hits as $h): ?>
            <tr>
                <td class="small nowrap"><?= View::e(Format::date($h['created_at'], true)) ?></td>
                <td class="mono small nowrap"><?= View::e($h['ip']) ?></td>
                <td class="num small"><?= Format::number((int) $h['ip_hits']) ?></td>
                <td class="small break muted"><?= View::e((string) ($h['user_agent'] ?: '-')) ?></td>
                <td class="small break muted"><?= View::e((string) ($h['referrer'] ?: '-')) ?></td>
                <td class="actions nowrap">
                    <?php if ($h['blocked']): ?><span class="badge badge-danger">Blacklisted</span>
                    <?php elseif ($h['mine']): ?><span class="badge">Your IP</span>
                    <?php elseif ($h['notrack']): ?><span class="badge" title="Settings → IPs → Notrack">Office</span>
                    <?php else: ?>
                        <button type="submit" form="nf-blacklist" name="ip" value="<?= View::e($h['ip']) ?>" class="btn-link danger" data-blacklist="<?= View::e($row['path']) ?>">Add to blacklist</button>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
