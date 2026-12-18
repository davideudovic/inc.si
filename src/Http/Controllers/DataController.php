<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\Datasets;
use App\Cms\MarketData;
use App\Core\Settings;

/** Content → Data: every figure the site processes and shows, where it comes from, how fresh it is and where it is used. */
final class DataController extends AdminController
{
    public const SECTION = 'content';

    /** Calculator data files in public/assets/data (data-calc reads them): file => [name, calculator, how to read the latest point]. */
    public const FILES = [
        'inflacija-si.json' => ['Inflacija v Sloveniji (SURS)', 'inflacija'],
        'btc-portfolio.json' => ['Portfelj z bitcoinom (mesečni donosi)', 'bitcoin'],
    ];

    public function index(): void
    {
        $groups = [];
        foreach (Datasets::all() as $d) {
            $groups[$d['collection']][$d['section']][] = $d;
        }
        $this->render('data/index', [
            'title' => 'Data',
            'subActive' => 'data',
            'groups' => $groups,
            'usage' => Datasets::usage(),
            'semaforRun' => Settings::get('semafor_last_run'),
            'semaforLog' => Settings::get('semafor_log'),
            'market' => MarketData::load(),
            'marketRun' => Settings::get('market_last_run'),
            'marketLog' => Settings::get('market_log'),
            'files' => $this->files(),
        ]);
    }

    public function edit(int $id): void
    {
        $d = null;
        foreach (Datasets::all() as $row) {
            if ((int) $row['id'] === $id) {
                $d = $row;
            }
        }
        $d ?? $this->redirect('data/', null, 'Data not found.');
        $this->render('data/form', [
            'title' => $d['name'],
            'subActive' => 'data',
            'item' => $d,
            'usage' => Datasets::usage()[$d['dkey']] ?? [],
            'points' => array_slice(array_reverse(Datasets::points($id)), 0, 120),
        ]);
    }

    public function save(int $id): void
    {
        $this->requireCsrf();
        $num = function (string $k, bool $required) use ($id): ?float {
            $v = str_replace(['–', '−', ' ', "\u{a0}"], ['-', '-', '', ''], $this->input($k));
            if ($v === '') {
                $required && $this->redirect("data/{$id}/edit/", null, 'Value is required.');
                return null;
            }
            // Slovenian notation: 1.234,5 → 1234.5; a lone dot with no comma is a decimal point (3.77).
            $v = str_contains($v, ',') ? str_replace(['.', ','], ['', '.'], $v) : $v;
            if (!is_numeric($v)) {
                $this->redirect("data/{$id}/edit/", null, ($k === 'value' ? 'Value' : 'Previous value') . ' must be a number, e.g. 36,4 or -0,14.');
            }
            return (float) $v;
        };
        $date = $this->input('data_date');
        if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $this->redirect("data/{$id}/edit/", null, 'Data date must be a date.');
        }
        $zone = $this->input('zone');
        $freq = $this->input('frequency');
        $f = [
            'name' => mb_substr($this->input('name'), 0, 190),
            'unit' => mb_substr($this->input('unit'), 0, 40),
            'decimals' => max(0, min(6, (int) $this->input('decimals'))),
            'signed' => isset($_POST['signed']) ? 1 : 0,
            'value' => $num('value', true),
            'prev_value' => $num('prev_value', false),
            'zone' => isset(Datasets::ZONES[$zone]) ? $zone : null,
            'note' => mb_substr(preg_replace('/\s+/u', ' ', $this->input('note')) ?? '', 0, 500),
            'data_date' => $date !== '' ? $date : null,
            // "Datum podatka: …" is built from the data date; keeping it as text would freeze the old date.
            'date_label' => str_starts_with($this->input('date_label'), 'Datum podatka:') ? '' : mb_substr($this->input('date_label'), 0, 255),
            'sources' => (string) ($_POST['sources'] ?? ''),
            'frequency' => isset(Datasets::FREQUENCIES[$freq]) ? $freq : 'daily',
            'update_mode' => $this->input('update_mode') === 'auto' ? 'auto' : 'manual',
        ];
        if ($f['name'] === '') {
            $this->redirect("data/{$id}/edit/", null, 'Name is required.');
        }
        if ($this->user['role'] !== 'admin') {
            [$f['sources']] = \App\Cms\HtmlGuard::clean($f['sources']); // only administrators may add executable code
        }
        Datasets::save($id, $f, (int) $this->user['id']);
        $this->redirect('data/', "Saved \"{$f['name']}\". Pages that show it are updated.");
    }

    /** POST (administrators): run the Tržni semafor update now (normally bin/cron.php every 6 hours). */
    public function refresh(): void
    {
        $this->requireCsrf();
        if ($this->user['role'] !== 'admin') {
            $this->redirect('data/', null, 'Only administrators can start an update.');
        }
        @set_time_limit(600);
        $r = \App\Cms\Semafor\Updater::run();
        $this->redirect('data/', $r['ok'] ? 'Tržni semafor updated.' : null, $r['ok'] ? null : 'Updated with errors: ' . implode(' | ', array_slice($r['log'], 1, 4)));
    }

    /** Calculator JSON files: name, source note, latest period, last change. */
    private function files(): array
    {
        $out = [];
        foreach (self::FILES as $file => [$name, $calc]) {
            $path = BASE_PATH . '/public/assets/data/' . $file;
            $j = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
            $latest = match ($file) {
                'inflacija-si.json' => $j['partialYear']['label'] ?? (string) max(array_keys($j['average'] ?? [0 => ''])),
                default => is_array($j['months'] ?? null) ? (string) end($j['months']) : '',
            };
            $out[] = ['file' => $file, 'name' => $name, 'calc' => $calc, 'exists' => is_file($path), 'source' => (string) ($j['_source'] ?? ''),
                      'latest' => $latest, 'modified' => is_file($path) ? gmdate('Y-m-d H:i:s', (int) filemtime($path)) : null,
                      'size' => is_file($path) ? (int) filesize($path) : 0];
        }
        return $out;
    }
}
