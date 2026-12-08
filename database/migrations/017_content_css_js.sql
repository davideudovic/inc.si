-- Code editor: per-page CSS (scoped to the page) and JS (admins only), stored next to the HTML body.
ALTER TABLE content ADD COLUMN css MEDIUMTEXT NOT NULL DEFAULT '' AFTER body;
ALTER TABLE content ADD COLUMN js MEDIUMTEXT NOT NULL DEFAULT '' AFTER css;
