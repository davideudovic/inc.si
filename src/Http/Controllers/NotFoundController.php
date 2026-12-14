<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Database;
use App\Core\IpRules;
use App\Core\NotFoundLogger;
use App\Core\Redirects;

final class NotFoundController extends AdminController
{
    public const SECTION = '404';

    public function index(): void
    {
        $db = Database::connection();
        $tab = $this->input('tab') === 'redirects' ? 'redirects' : 'log';
        $showIgnored = $this->input('ignored') === '1';
        $q = $this->input('q');

        $log = $db->prepare('SELECT * FROM not_found_log WHERE ignored = ? AND path LIKE ? ORDER BY hits DESC, last_seen_at DESC LIMIT 200');
        $log->execute([$showIgnored ? 1 : 0, "%{$q}%"]);
        $redirects = $db->prepare('SELECT * FROM redirects WHERE source_path LIKE ? OR target_url LIKE ? ORDER BY created_at DESC LIMIT 500');
        $redirects->execute(["%{$q}%", "%{$q}%"]);

        $edit = null;
        if ($eid = (int) $this->input('edit')) {
            $s = $db->prepare('SELECT * FROM redirects WHERE id = ?');
            $s->execute([$eid]);
            $edit = $s->fetch() ?: null;
        }

        $this->render('notfound/index', [
            'title' => '404 & Redirects',
            'tab' => $tab,
            'log' => $log->fetchAll(),
            'redirects' => $redirects->fetchAll(),
            'counts' => $db->query('SELECT (SELECT COUNT(*) FROM not_found_log WHERE ignored = 0) open404, (SELECT COUNT(*) FROM redirects) redirects')->fetch(),
            'showIgnored' => $showIgnored,
            'q' => $q,
            'edit' => $edit,
            'prefillSource' => $this->input('source'),
        ]);
    }

    /**
     * GET 404/{id}/hits: the latest hits of one 404 path (time, IP, browser, referrer) as an HTML fragment;
     * admin.js slides it open under the row. Per IP: how many 404s it caused in the kept period.
     */
    public function hits(int $id): void
    {
        $db = Database::connection();
        $log = $db->prepare('SELECT id, path FROM not_found_log WHERE id = ?');
        $log->execute([$id]);
        $row = $log->fetch() ?: null;
        $hits = [];
        if ($row) {
            $q = $db->prepare('SELECT h.*, (SELECT COUNT(*) FROM not_found_hits o WHERE o.ip = h.ip) AS ip_hits
                               FROM not_found_hits h WHERE h.log_id = ? ORDER BY h.id DESC LIMIT ' . NotFoundLogger::HITS_PER_PATH);
            $q->execute([$id]);
            $hits = $q->fetchAll();
            foreach ($hits as &$h) {
                $h['blocked'] = IpRules::isBlocked($h['ip']);
                $h['notrack'] = IpRules::isNoTrack($h['ip']);
                $h['mine'] = $h['ip'] === (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            }
            unset($h);
        }
        header('Cache-Control: no-store');
        header('Content-Type: text/html; charset=utf-8');
        echo \App\Core\View::render('admin/notfound/_hits', ['row' => $row, 'hits' => $hits]);
        exit;
    }

    /** POST 404/blacklist: add one IP (404 hits, Statistics → Visitors) to Settings → IPs → Blacklisted IPs. */
    public function blacklist(): void
    {
        $this->requireCsrf();
        $ip = trim($this->input('ip'));
        $note = mb_substr($this->input('path'), 0, 80);
        $back = $this->input('back') === 'visitors' ? 'stats/visitors/' : '404/' . ($this->input('ignored') === '1' ? '?ignored=1' : '');
        $error = IpRules::add(IpRules::BLACKLIST, $ip, trim(($this->input('back') === 'visitors' ? 'obisk ' : '404 ') . $note . ' ' . gmdate('Y-m-d')));
        if ($error) {
            $this->redirect($back, null, $error);
        }
        $this->redirect($back, "{$ip} is blacklisted: it gets 403 on the whole site. Undo in Settings → IPs.");
    }

    public function saveRedirect(): void
    {
        $this->requireCsrf();
        $db = Database::connection();
        $id = (int) $this->input('id') ?: null;
        $source = $this->input('source_path');
        $parsed = parse_url($source);
        $source = Redirects::normalize(($parsed['path'] ?? $source) . (isset($parsed['query']) ? '?' . $parsed['query'] : ''));
        $code = in_array($c = (int) $this->input('status_code'), [301, 302, 307, 308, 410], true) ? $c : 301;
        $target = $code === 410 ? '' : $this->input('target_url');
        $back = 'redirects' . ($id ? "&edit={$id}" : '');

        if ($source === '/' && $code !== 410 && $target === '') {
            $this->redirect("404/?tab={$back}", null, 'Source path is required.');
        }
        if ($code !== 410) {
            if ($target === '' || (!str_starts_with($target, '/') && !filter_var($target, FILTER_VALIDATE_URL))) {
                $this->redirect("404/?tab={$back}", null, 'Target must be a path (/new-page) or a full URL (https://…).');
            }
            if (str_starts_with($target, '/') && Redirects::normalize($target) === $source) {
                $this->redirect("404/?tab={$back}", null, 'Source and target are the same - that would loop.');
            }
        }
        $dupe = $db->prepare('SELECT id FROM redirects WHERE source_path = ? AND id <> ?');
        $dupe->execute([$source, $id ?? 0]);
        if ($dupe->fetchColumn()) {
            $this->redirect("404/?tab={$back}", null, "A redirect for {$source} already exists.");
        }

        if ($id) {
            $db->prepare('UPDATE redirects SET source_path = ?, target_url = ?, status_code = ?, is_auto = 0 WHERE id = ?')
               ->execute([$source, $target, $code, $id]);
        } else {
            $db->prepare('INSERT INTO redirects (source_path, target_url, status_code) VALUES (?, ?, ?)')->execute([$source, $target, $code]);
        }
        // The URL is handled now - clear it from the 404 log.
        $db->prepare('DELETE FROM not_found_log WHERE path = ? OR path = ?')->execute([$source, $source . '/']);
        $this->redirect('404/?tab=redirects', "Redirect saved: {$source} → " . ($code === 410 ? '410 Gone' : $target));
    }

    public function deleteRedirect(int $id): void
    {
        $this->requireCsrf();
        Database::connection()->prepare('DELETE FROM redirects WHERE id = ?')->execute([$id]);
        $this->redirect('404/?tab=redirects', 'Redirect deleted.');
    }

    /** Bulk actions on the 404 log: ignore / unignore / delete / clear */
    public function logAction(): void
    {
        $this->requireCsrf();
        $db = Database::connection();
        $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
        $action = $this->input('action');

        if ($action === 'clear') {
            $db->exec('DELETE FROM not_found_log WHERE ignored = 0');
            $this->redirect('404/', '404 log cleared.');
        }
        if (!$ids) {
            $this->redirect('404/', null, 'Select at least one URL.');
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        match ($action) {
            'ignore'   => $db->prepare("UPDATE not_found_log SET ignored = 1 WHERE id IN ($in)")->execute($ids),
            'unignore' => $db->prepare("UPDATE not_found_log SET ignored = 0 WHERE id IN ($in)")->execute($ids),
            'delete'   => $db->prepare("DELETE FROM not_found_log WHERE id IN ($in)")->execute($ids),
            default    => null,
        };
        $this->redirect('404/' . ($this->input('ignored') === '1' ? '?ignored=1' : ''), count($ids) . ' URL(s) updated.');
    }
}
