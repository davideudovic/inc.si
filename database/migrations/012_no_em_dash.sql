-- Typography rule (2026-12-02): the em dash (U+2014, bytes E2 80 94) is never used; replace it with "-".
UPDATE content SET title = REPLACE(title, _utf8mb4 X'E28094', '-'), excerpt = REPLACE(excerpt, _utf8mb4 X'E28094', '-'), body = REPLACE(body, _utf8mb4 X'E28094', '-'),
       meta_title = REPLACE(meta_title, _utf8mb4 X'E28094', '-'), meta_description = REPLACE(meta_description, _utf8mb4 X'E28094', '-');
UPDATE templates SET body = REPLACE(body, _utf8mb4 X'E28094', '-'), data = REPLACE(data, _utf8mb4 X'E28094', '-'), name = REPLACE(name, _utf8mb4 X'E28094', '-');
UPDATE media SET alt = REPLACE(alt, _utf8mb4 X'E28094', '-'), title = REPLACE(title, _utf8mb4 X'E28094', '-');
UPDATE categories SET name = REPLACE(name, _utf8mb4 X'E28094', '-'), description = REPLACE(description, _utf8mb4 X'E28094', '-');
UPDATE settings SET value = REPLACE(value, _utf8mb4 X'E28094', '-');
