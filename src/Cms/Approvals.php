<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\{Config, Database, Mailer, Settings};

/**
 * Content from the API that waits for a person: changes to published content (pending_changes), page JavaScript
 * (pending_js), and new drafts from keys that may not publish. Each new case is e-mailed to the approval address
 * (Settings → E-mail, default spletnastran@inc.si) and listed on the dashboard until it is handled.
 */
final class Approvals
{
    /** @return list<array> id, title, status, path, js, changes, draft, since, key_name */
    public static function pending(): array
    {
        return Database::connection()->query(
            "SELECT c.id, c.title, c.status, c.path, c.updated_at,
                    c.pending_js IS NOT NULL AS js, c.pending_changes IS NOT NULL AS changes,
                    (c.status = 'draft' AND c.created_by_key_id IS NOT NULL AND ck.can_publish = 0 AND c.pending_js IS NULL) AS draft,
                    COALESCE(c.pending_at, JSON_VALUE(c.pending_changes, '$.at'), c.created_at) AS since,
                    COALESCE(pk.name, ck.name) AS key_name
             FROM content c
             LEFT JOIN api_keys ck ON ck.id = c.created_by_key_id
             LEFT JOIN api_keys pk ON pk.id = COALESCE(c.pending_key_id, JSON_VALUE(c.pending_changes, '$.key_id'))
             WHERE c.pending_js IS NOT NULL OR c.pending_changes IS NOT NULL
                OR (c.status = 'draft' AND c.created_by_key_id IS NOT NULL AND ck.can_publish = 0)
             ORDER BY since DESC"
        )->fetchAll();
    }

    /** E-mail one new case. $what: short Slovenian description, e.g. "predlaga spremembe objavljene vsebine". */
    public static function notify(int $id, string $title, string $what, string $keyName, string $baseUrl): void
    {
        $to = Mailer::parseList((string) Settings::get('approval_email'));
        if (!$to) {
            return;
        }
        $admin = rtrim($baseUrl, '/') . Config::get('app.admin_path');
        try {
            Mailer::send($to, 'Čaka na odobritev: ' . mb_substr($title, 0, 90) . ' | ' . Settings::get('site_name'),
                "Ključ API \"{$keyName}\" {$what}.\n\nNaslov: {$title}\n\n"
                . "Preglej in odobri: {$admin}/content/{$id}/edit/\n"
                . "Vse, kar čaka na odobritev: {$admin}/\n\n"
                . "Naslov za ta obvestila spremenite v Settings > E-mail.");
        } catch (\Throwable) {
            // the content is saved either way; the dashboard still lists it
        }
    }
}
