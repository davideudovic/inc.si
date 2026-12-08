-- Category names are shown publicly (breadcrumbs, article eyebrow, listing title): use the site language.
UPDATE categories SET name = 'Strani' WHERE slug = 'pages' AND name = 'Pages';
UPDATE categories SET name = 'Blog', description = 'Članki, analize in izobraževalne vsebine' WHERE slug = 'posts' AND name = 'Posts';
UPDATE categories SET name = 'Skrite strani' WHERE slug = 'noindex' AND name = 'Noindex';
