-- New tables without an explicit charset take the database default; on the production server that was latin1.
-- Make the default utf8mb4_unicode_ci (like every table) and fix the migrations table created by bin/migrate.php.
ALTER DATABASE CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE migrations CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
