<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\ApiGuide;
use App\Cms\ApiKeys;
use App\Cms\ContentRepo;
use App\Cms\PageAssets;
use App\Core\Database;
use App\Core\Redirects;
use App\Core\Session;
use App\Core\Settings;

/** Admin → API: access keys for AI assistants, request log (with restore), instructions. Administrators only. */
final class ApiAdminController extends AdminController
{
    public const SECTION = 'api';
    protected ?string $requiredRole = 'admin';

    public function index(): void
    {
        $keys = Database::connection()->query(
            "SELECT k.*, (SELECT COUNT(*) FROM api_log l WHERE l.key_id = k.id) AS requests
             FROM api_keys k ORDER BY k.revoked_at IS NOT NULL, k.created_at DESC"
        )->fetchAll();
        $new = Session::flash('api_new');
        $new = $new ? json_decode($new, true) : null;
        $data = $this->connectData();
        $this->render('api/index', [
            'title' => 'AI assistants', 'subActive' => 'list', 'keys' => $keys,
            'authors' => \App\Cms\Authors::options(), 'categories' => ApiGuide::categories(),
            'new' => $new, 'prompt' => $new ? $this->prompt($new['public'] . '.' . $new['secret'], !empty($new['permanent']), $data['apiUrl']) : null,
        ] + $data);
    }

    public function create(): void
    {
        $this->requireCsrf();
        $name = trim($this->input('name'));
        if ($name === '') {
            $this->redirect('api/', null, 'Give the key a name, e.g. "Claude - David".');
        }
        $perms = $this->permsFromForm();
        if (empty($_POST['categories'])) {
            $this->redirect('api/', null, 'Choose at least one section the key may work in.');
        }
        // Permanence is chosen only here: the prompt shown once after creating says how long the key works.
        $permanent = $this->input('access') === 'permanent';
        if ($permanent && $this->input('understand') !== '1') {
            $this->redirect('api/#create', null, 'A permanent key works until you revoke it: tick the box to confirm.');
        }
        [$id, $public, $secret] = ApiKeys::create($name, $perms, (int) $this->user['id'], $permanent);
        Session::flash('api_new', json_encode(['id' => $id, 'name' => $name, 'public' => $public, 'secret' => $secret, 'permanent' => $permanent]));
        $this->redirect('api/#new-key', $permanent ? "Permanent key \"{$name}\" created. Copy the message for the assistant now." : "Key \"{$name}\" created. It works for 1 hour. Copy the message for the assistant now.");
    }

    public function permissions(int $id): void
    {
        $k = ApiKeys::find($id) ?? $this->redirect('api/', null, 'Key not found.');
        $this->render('api/permissions', ['title' => 'Key permissions', 'subActive' => 'list', 'k' => $k,
            'authors' => \App\Cms\Authors::options(), 'categories' => ApiGuide::categories()]);
    }

    public function savePermissions(int $id): void
    {
        $this->requireCsrf();
        $k = ApiKeys::find($id) ?? $this->redirect('api/', null, 'Key not found.');
        if (empty($_POST['categories'])) {
            $this->redirect("api/keys/{$id}/permissions/", null, 'Choose at least one section the key may work in.');
        }
        ApiKeys::savePerms($id, $this->permsFromForm());
        $this->redirect('api/', "Permissions of \"{$k['name']}\" saved. They apply to its next request.");
    }

    /** Permission fields from the form; an unticked box is not sent, so every box is read explicitly. */
    private function permsFromForm(): array
    {
        $cats = $_POST['categories'] ?? [];
        return [
            'author_id' => (int) $this->input('author_id') ?: null,
            'can_create' => $this->input('can_create') === '1', 'can_publish' => $this->input('can_publish') === '1',
            'edit_scope' => $this->input('edit_scope'), 'categories' => is_array($cats) ? array_map('strval', $cats) : [],
            'can_automations' => $this->input('can_automations') === '1', 'review_live' => $this->input('review_live') === '1',
            'notify_admins' => $this->input('notify_admins') === '1',
            'daily_limit' => (int) $this->input('daily_limit') ?: null,
        ];
    }

    public function keyAction(int $id, string $action): void
    {
        $this->requireCsrf();
        $k = ApiKeys::find($id) ?? $this->redirect('api/', null, 'Key not found.');
        $name = $k['name'];
        switch ($action) {
            case 'extend':
                ApiKeys::extend($id);
                $this->redirect('api/', "\"{$name}\" extended by 1 hour.");
            case 'limit':
                ApiKeys::limit($id);
                $this->redirect('api/', "\"{$name}\" is limited again: access ends in 1 hour.");
            case 'revoke':
                ApiKeys::revoke($id);
                $this->redirect('api/', "\"{$name}\" revoked. It can no longer connect.");
            case 'publish-on':
                ApiKeys::setPublish($id, true);
                $this->redirect('api/', "\"{$name}\" may now publish and edit published content.");
            case 'publish-off':
                ApiKeys::setPublish($id, false);
                $this->redirect('api/', "\"{$name}\" may now only work on drafts.");
        }
        $this->redirect('api/');
    }

    public function log(): void
    {
        $key = (int) $this->input('key') ?: null;
        $s = Database::connection()->prepare(
            'SELECT l.id, l.key_id, l.method, l.path, l.status, l.content_id, l.media_id, l.summary, l.before_json IS NOT NULL AS has_before,
                    l.restored_at, l.ip, l.created_at, k.name AS key_name, c.title AS content_title
             FROM api_log l LEFT JOIN api_keys k ON k.id = l.key_id LEFT JOIN content c ON c.id = l.content_id
             WHERE (? IS NULL OR l.key_id = ?) ORDER BY l.id DESC LIMIT 300'
        );
        $s->execute([$key, $key]);
        $this->render('api/log', [
            'title' => 'API log', 'subActive' => 'log', 'rows' => $s->fetchAll(), 'keyFilter' => $key,
            'keys' => Database::connection()->query('SELECT id, name FROM api_keys ORDER BY name')->fetchAll(),
        ]);
    }

    /** Put back the content as it was before one API update. The current version is logged too, so this can be undone. */
    public function restore(int $logId): void
    {
        $this->requireCsrf();
        $q = Database::connection()->prepare('SELECT * FROM api_log WHERE id = ?');
        $q->execute([$logId]);
        $row = $q->fetch();
        $before = $row && $row['before_json'] ? json_decode((string) $row['before_json'], true) : null;
        if ($before && ($before['_type'] ?? '') === 'automation') {
            $this->redirect('api/log/', null, 'E-mail automations were removed (they are run by the central lead system now); nothing to restore.');
        }
        $current = $before ? ContentRepo::find((int) $before['id']) : null;
        if (!$before || !$current) {
            $this->redirect('api/log/', null, 'Nothing to restore (the item no longer exists).');
        }
        $db = Database::connection();
        $cols = ['category_id', 'parent_id', 'title', 'slug', 'path', 'excerpt', 'body', 'css', 'js', 'author_id', 'status', 'meta_title', 'meta_description',
                 'focus_keyword', 'featured_media_id', 'published_at', 'pending_js', 'pending_publish', 'pending_key_id', 'pending_at'];
        $defaults = ['css' => '', 'js' => '', 'author_id' => $current['author_id'], 'pending_js' => null, 'pending_publish' => 0, 'pending_key_id' => null, 'pending_at' => null];
        $db->prepare('UPDATE content SET ' . implode(', ', array_map(fn($c) => "{$c} = ?", $cols)) . ' WHERE id = ?')
           ->execute([...array_map(fn($c) => array_key_exists($c, $before) ? $before[$c] : $defaults[$c], $cols), $current['id']]);
        if ($current['status'] === 'published' && $current['path'] !== $before['path']) {
            Redirects::auto($current['path'], $before['path']);
        }
        if ($current['path'] !== $before['path']) {
            ContentRepo::rebuildChildPaths((int) $current['id']);
        }
        ContentRepo::syncMediaUsage((int) $current['id'], $before['featured_media_id'] ? (int) $before['featured_media_id'] : null, (string) $before['body']);
        PageAssets::purge((int) $current['id']);
        $db->prepare('INSERT INTO api_log (key_id, method, path, status, content_id, summary, before_json, ip, created_at) VALUES (NULL, ?, ?, 200, ?, ?, ?, ?, UTC_TIMESTAMP())')
           ->execute(['ADMIN', 'restore', $current['id'], mb_substr("Restored \"{$before['title']}\" to the version before log #{$logId} (by {$this->user['email']})", 0, 255),
                      json_encode($current, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $_SERVER['REMOTE_ADDR'] ?? null]);
        $db->prepare('UPDATE api_log SET restored_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$logId]);
        $this->redirect('api/log/', "Restored \"{$before['title']}\". The replaced version is in the log, so you can undo this.");
    }

    public function instructions(): void
    {
        $sample = ['name' => 'Example key', 'public_id' => 'inc_pk_…', 'can_publish' => 0, 'expires_at' => gmdate('Y-m-d H:i:s', time() + 3600), 'revoked_at' => null];
        $this->render('api/instructions', [
            'title' => 'API instructions', 'subActive' => 'instructions',
            'rules' => ApiGuide::rules(), 'custom' => trim((string) Settings::get('api_rules')) !== '',
            'preview' => ApiGuide::instructions($sample, rtrim((string) Settings::get('site_url'), '/')),
        ]);
    }

    public function saveInstructions(): void
    {
        $this->requireCsrf();
        $rules = str_replace("\u{2014}", '-', trim((string) ($_POST['api_rules'] ?? '')));
        if ($this->input('reset') === '1' || $rules === trim(ApiGuide::DEFAULT_RULES)) {
            $rules = '';
        }
        Settings::save(['api_rules' => mb_substr($rules, 0, 20000)]);
        $this->redirect('api/instructions/', $rules === '' ? 'Site rules reset to the default.' : 'Site rules saved. Assistants get them with the next GET /api/v1/instructions.');
    }

    /** The one message the admin pastes into the assistant after creating a key: address, token, steps, rules. */
    private function prompt(string $token, bool $permanent, string $apiBase): string
    {
        return "Povezal te bom s CMS-jem spletne strani inc.si (Incrementum d.o.o.) prek REST API-ja.\n\n"
            . "Osnovni URL: {$apiBase}\n"
            . "Avtorizacija: vsaki zahtevi dodaj glavo\nAuthorization: Bearer {$token}\n"
            . "Opis API-ja (OpenAPI): {$apiBase}/openapi.json\n\n"
            . "Postopek:\n"
            . "1. Najprej pokliči GET {$apiBase}/instructions in navodila v celoti preberi. Dokler jih ne prebereš, API zavrne vse ostale zahteve. Vsebujejo potek objave, pravila strani in grafično podobo (design system).\n"
            . "2. Nato pokliči GET {$apiBase}/elements in uporabljaj samo komponente od tam.\n"
            . "3. Pri vsakem odgovoru preveri polje \"warnings\" in popravi, kar je navedeno.\n"
            . "4. Ko končaš, mi sporoči naslov, status in povezavo edit_url za pregled v adminu.\n\n"
            . "Zahteve pošiljaj sam iz svojega okolja (izvajanje kode ali spletne zahteve), ne prek brskalnika. Če domena inc.si v tvojem okolju ni dosegljiva, mi to povej in ne išči druge poti.\n"
            . "Grafov ne nalagaj kot sliko: zapiši jih kot figure.chart s tabelo podatkov (razdelek Charts v navodilih). Slike nalagaj z javne povezave (url) ali kot multipart datoteko; base64 samo za majhne datoteke.\n"
            . "Tvoje pravice so v navodilih in v GET {$apiBase} (polje key.permissions). Zahteve izven njih API zavrne (403); v tem primeru mi to sporoči.\n"
            . "Nove vsebine shrani kot osnutek (draft), razen če te izrecno prosim za objavo in ti ključ to dovoli. Ničesar ne moreš izbrisati.\n"
            . "Izjema so testi: če te prosim za test, ga ustvari v kategoriji testing. Tam se objavi takoj na naslovu /test/..., odpre pa se samo z geslom. Če test potrebuje CSS ali JavaScript, mi na kratko povej, kaj koda naredi, in jo pošlji s \"confirm_code\": true, ko potrdim.\n"
            . ($permanent
                ? "Ključ velja, dokler ga skrbnik ne prekliče. Na začetku vsakega novega pogovora znova preberi navodila (GET {$apiBase}/instructions), ker se lahko spremenijo.\n"
                : "Ključ velja 1 uro. Ko poteče, API vrne napako 401; takrat mi povej, da ga podaljšam.\n")
            . "Žetona ne zapisuj v vsebino, datoteke ali kodo in ga ne deli naprej.\n\n"
            . "Ko si pripravljen, potrdi, da si prebral navodila, in počakaj na mojo nalogo.";
    }

    /** Old Admin → API → Connect AI page: merged into the keys page. */
    public function connect(): void
    {
        $this->redirect('api/');
    }

    /** API addresses and GPT instructions for the AI assistants page. */
    private function connectData(): array
    {
        $site = rtrim((string) Settings::get('site_url'), '/') ?: 'https://inc.si';
        return [
            'apiUrl' => "{$site}/api/v1", 'openapiUrl' => "{$site}/api/v1/openapi.json",
            'gptInstructions' => "Pred vsako nalogo pokliči getInstructions in v celoti upoštevaj navodila, ki jih vrne. Nato pokliči getElements.\n"
                . "Vsebino ustvarjaj in urejaj samo prek teh Actions. Slike, ki ti jih dodam v klepet, naloži z uploadMedia (openaiFileIdRefs).\n"
                . "Grafov nikoli ne nalagaj kot sliko: zapiši jih kot figure.chart s tabelo podatkov, kot opisujejo navodila.\n"
                . "Če API zahtevo zavrne, mi sporoči razlog iz odgovora. Ničesar ne objavi, razen če te izrecno prosim. Izjema so testi v kategoriji testing: objavijo se takoj, odprejo pa se samo z geslom. Za CSS in JavaScript v testu me prej vprašaj; ko potrdim, pošlji confirm_code: true.",
        ];
    }
}
