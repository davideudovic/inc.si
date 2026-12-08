CREATE TABLE IF NOT EXISTS categories (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(120) NOT NULL,
    slug        VARCHAR(120) NOT NULL UNIQUE,
    url_prefix  VARCHAR(120) NOT NULL DEFAULT '',
    description TEXT NULL,
    noindex     TINYINT(1)   NOT NULL DEFAULT 0,
    in_sitemap  TINYINT(1)   NOT NULL DEFAULT 1,
    show_date   TINYINT(1)   NOT NULL DEFAULT 0,
    sort_order  INT          NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO categories (name, slug, url_prefix, description, noindex, in_sitemap, show_date, sort_order) VALUES
 ('Pages',   'pages',   '',     'Static pages (About, Services, Contact ...)', 0, 1, 0, 1),
 ('Posts',   'posts',   'blog', 'Blog posts and articles',                    0, 1, 1, 2),
 ('Noindex', 'noindex', '',     'Pages hidden from search engines (thank-you pages, legal, landing tests)', 1, 0, 0, 3);

CREATE TABLE IF NOT EXISTS media (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    path          VARCHAR(255) NOT NULL UNIQUE,
    original_name VARCHAR(255) NOT NULL,
    mime          VARCHAR(100) NOT NULL,
    kind          ENUM('image','video') NOT NULL,
    size          INT UNSIGNED NOT NULL,
    width         INT UNSIGNED NULL,
    height        INT UNSIGNED NULL,
    alt           VARCHAR(255) NOT NULL DEFAULT '',
    title         VARCHAR(255) NOT NULL DEFAULT '',
    uploaded_by   INT UNSIGNED NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_kind (kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS content (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id       INT UNSIGNED NOT NULL,
    title             VARCHAR(255) NOT NULL,
    slug              VARCHAR(190) NOT NULL,
    path              VARCHAR(400) NOT NULL,
    excerpt           TEXT NULL,
    body              MEDIUMTEXT NULL,
    status            ENUM('draft','published') NOT NULL DEFAULT 'draft',
    meta_title        VARCHAR(255) NOT NULL DEFAULT '',
    meta_description  VARCHAR(400) NOT NULL DEFAULT '',
    focus_keyword     VARCHAR(120) NOT NULL DEFAULT '',
    canonical_url     VARCHAR(500) NOT NULL DEFAULT '',
    robots            ENUM('inherit','index','noindex') NOT NULL DEFAULT 'inherit',
    featured_media_id INT UNSIGNED NULL,
    author_id         INT UNSIGNED NULL,
    published_at      DATETIME NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_path (path),
    INDEX idx_cat_status (category_id, status),
    CONSTRAINT fk_content_category FOREIGN KEY (category_id) REFERENCES categories(id),
    CONSTRAINT fk_content_media    FOREIGN KEY (featured_media_id) REFERENCES media(id) ON DELETE SET NULL,
    CONSTRAINT fk_content_author   FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS media_usage (
    media_id   INT UNSIGNED NOT NULL,
    content_id INT UNSIGNED NOT NULL,
    context    VARCHAR(30)  NOT NULL,
    PRIMARY KEY (media_id, content_id, context),
    CONSTRAINT fk_usage_media   FOREIGN KEY (media_id)   REFERENCES media(id)   ON DELETE CASCADE,
    CONSTRAINT fk_usage_content FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS redirects (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_path VARCHAR(500) NOT NULL,
    target_url  VARCHAR(500) NOT NULL DEFAULT '',
    status_code SMALLINT     NOT NULL DEFAULT 301,
    is_auto     TINYINT(1)   NOT NULL DEFAULT 0,
    hits        INT UNSIGNED NOT NULL DEFAULT 0,
    last_hit_at DATETIME     NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_source (source_path(190))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS not_found_log (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    path          VARCHAR(500) NOT NULL,
    hits          INT UNSIGNED NOT NULL DEFAULT 1,
    last_referrer VARCHAR(500) NULL,
    last_agent    VARCHAR(255) NULL,
    ignored       TINYINT(1)   NOT NULL DEFAULT 0,
    first_seen_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_path (path(190))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS templates (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(120) NOT NULL,
    tkey       VARCHAR(60)  NOT NULL UNIQUE,
    body       MEDIUMTEXT   NULL,
    data       JSON         NULL,
    is_active  TINYINT(1)   NOT NULL DEFAULT 1,
    is_system  TINYINT(1)   NOT NULL DEFAULT 0,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO templates (name, tkey, body, data, is_system) VALUES
 ('Header', 'header', '', '{"logo_media_id":"","nav":"Domov|/\\nBlog|/blog","cta_label":"","cta_url":""}', 1),
 ('Footer', 'footer', '<p>&copy; {year} Incrementum</p>', '{}', 1),
 ('Cookie notice', 'cookie-notice',
  '<p>Na spletni strani uporabljamo piškotke za analitiko in izboljšanje uporabniške izkušnje.</p>',
  '{"accept_label":"Sprejmem","reject_label":"Zavrnem","policy_label":"Več o piškotkih","policy_content_id":"","position":"bottom","blocks_analytics":"1"}', 1);

CREATE TABLE IF NOT EXISTS settings (
    name  VARCHAR(100) PRIMARY KEY,
    value TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
