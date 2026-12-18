-- 2026-12-18 (user decision): Tržni semafor updates itself (App\Cms\Semafor\Updater via bin/cron.php, every 6 hours).
-- A dataset can be switched back to "By hand" in Content → Data; the updater then leaves it alone.
UPDATE datasets SET update_mode = 'auto' WHERE collection = 'semafor';
